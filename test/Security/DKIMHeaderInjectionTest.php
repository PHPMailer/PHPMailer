<?php

/**
 * PHPMailer - PHP email transport unit tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @author    Andy Prevost
 * @copyright 2012 - 2020 Marcus Bointon
 * @copyright 2004 - 2009 Andy Prevost
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test\Security;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\Test\PreSendTestCase;
use ReflectionMethod;

/**
 * Test that the DKIM properties cannot be used to inject message headers (GHSA-69mx-xjj2-3m35).
 *
 * Line breaks in `DKIM_domain`, `DKIM_selector` or `DKIM_identity` end the DKIM-Signature
 * header line, allowing a caller-controlled value to add headers to the generated message.
 * All three values are now validated before they are used to build the signature.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 * @covers \PHPMailer\PHPMailer\PHPMailer::DKIM_Add
 * @covers \PHPMailer\PHPMailer\PHPMailer::validateDKIMSelector
 *
 * @group dkim
 */
final class DKIMHeaderInjectionTest extends PreSendTestCase
{
    /**
     * Whether or not to initialize the PHPMailer object to throw exceptions.
     *
     * @var bool|null
     */
    const USE_EXCEPTIONS = true;

    /**
     * Reference to the signing key, shared between tests via getPrivateKey().
     *
     * @var string|null
     */
    private static $keyText;

    /**
     * Provide a signing key, generating one on first use.
     *
     * @return string
     */
    private function getPrivateKey()
    {
        if (self::$keyText === null) {
            $config = $this->getKeyConfig();
            $pk = $this->makeKey();
            openssl_pkey_export($pk, $keyText, null, ['config' => $config['config']]);
            self::$keyText = $keyText;
        }

        return self::$keyText;
    }

    /**
     * Set up a mailer that is ready to DKIM sign.
     *
     * The mailer is deliberately *not* DKIM-configured; use the setters in the tests.
     */
    private function setUpSigner()
    {
        $this->Mail->Subject .= ': DKIM header injection';
        $this->Mail->Body = 'DKIM header injection test';
        $this->Mail->DKIM_private_string = $this->getPrivateKey();

        return $this->Mail;
    }

    /**
     * Call the protected selector validation method on the test mailer.
     *
     * @param string $selector
     *
     * @return bool
     */
    private function validateSelector($selector)
    {
        $validator = new ReflectionMethod(PHPMailer::class, 'validateDKIMSelector');
        if (PHP_VERSION_ID < 80100) {
            //setAccessible is only needed in PHP < 8.1
            $validator->setAccessible(true);
        }

        return $validator->invoke($this->Mail, $selector);
    }

    /**
     * Test that a line break in a DKIM property cannot inject an extra message header.
     *
     * @requires extension openssl
     *
     * @dataProvider dataDKIMPropertyInjection
     *
     * @param string $property Name of the public DKIM property to attack.
     */
    public function testDKIMPropertyInjection($property)
    {
        $Mail = $this->setUpSigner();
        $Mail->DKIM_domain = 'example.com';
        $Mail->DKIM_selector = 'phpmailer';
        $Mail->DKIM_identity = 'sender@example.com';

        $Mail->{$property} = "value\r\nX-PHPMailer-DKIM-Probe: {$property}";
        $Mail->preSend();

        // The injected header must not be present in the generated message.
        self::assertStringNotContainsString(
            "X-PHPMailer-DKIM-Probe: {$property}",
            $Mail->getSentMIMEMessage(),
            "Header injection was possible via {$property}"
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataDKIMPropertyInjection()
    {
        return [
            'DKIM_domain' => ['DKIM_domain'],
            'DKIM_selector' => ['DKIM_selector'],
            'DKIM_identity' => ['DKIM_identity'],
        ];
    }

    /**
     * Test that a valid identity is still included in the DKIM-Signature header.
     *
     * @requires extension openssl
     *
     * @dataProvider dataDKIMIdentity
     *
     * @param string $identity Valid `i=` identity value.
     */
    public function testValidIdentityIsSigned($identity)
    {
        $Mail = $this->setUpSigner();
        $Mail->DKIM_domain = 'example.com';
        $Mail->DKIM_selector = 'phpmailer';
        $Mail->DKIM_identity = $identity;
        $Mail->preSend();

        self::assertStringContainsString(
            " i={$identity};",
            $Mail->getSentMIMEMessage(),
            "Valid identity {$identity} was not included in the signature"
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataDKIMIdentity()
    {
        return [
            'email address' => ['sender@example.com'],
            'domain only' => ['@example.com'],
            'subdomain' => ['sender@mail.example.com'],
        ];
    }

    /**
     * Test that an invalid identity is omitted from the DKIM-Signature header.
     *
     * @requires extension openssl
     *
     * @dataProvider dataDKIMIdentityInvalid
     *
     * @param string $identity Invalid `i=` identity value.
     */
    public function testInvalidIdentityIsOmitted($identity)
    {
        $Mail = $this->setUpSigner();
        $Mail->DKIM_domain = 'example.com';
        $Mail->DKIM_selector = 'phpmailer';
        $Mail->DKIM_identity = $identity;
        $Mail->preSend();

        // The invalid value must not be included in the generated message.
        self::assertStringNotContainsString(
            " i={$identity}",
            $Mail->getSentMIMEMessage(),
            "Invalid identity {$identity} should not have been included in the signature"
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataDKIMIdentityInvalid()
    {
        return [
            'not an address' => ['example.com'],
            'missing domain' => ['sender@'],
            'double at' => ['sender@@example.com'],
            'space' => ['sender@bad host.com'],
        ];
    }

    /**
     * Test that an invalid selector disables DKIM signing.
     *
     * @requires extension openssl
     *
     * @dataProvider dataDKIMSelectorInvalid
     *
     * @param string $selector Invalid selector value.
     */
    public function testInvalidSelectorDisablesSigning($selector)
    {
        $Mail = $this->setUpSigner();
        $Mail->DKIM_domain = 'example.com';
        $Mail->DKIM_selector = $selector;
        $Mail->preSend();

        self::assertStringNotContainsString(
            'DKIM-Signature: ',
            $Mail->getSentMIMEMessage(),
            "Invalid selector {$selector} should have disabled signing"
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataDKIMSelectorInvalid()
    {
        $injection = 'phpmailer' . "\r\n" . 'X-PHPMailer-DKIM-Probe: selector';

        return [
            'empty' => [''],
            'line breaks (header injection)' => [$injection],
            'space' => ['php mailer'],
            'tab' => ["php\tmailer"],
            'leading dot' => ['.phpmailer'],
            'trailing dot' => ['phpmailer.'],
            'empty label' => ['phpmailer..dkim'],
            'leading dash' => ['-phpmailer'],
            'trailing dash' => ['phpmailer-'],
        ];
    }

    /**
     * Test that an invalid domain disables DKIM signing.
     *
     * @requires extension openssl
     *
     * @dataProvider dataDKIMDomainInvalid
     *
     * @param string $domain Invalid domain value.
     */
    public function testInvalidDomainDisablesSigning($domain)
    {
        $Mail = $this->setUpSigner();
        $Mail->DKIM_domain = $domain;
        $Mail->DKIM_selector = 'phpmailer';
        $Mail->preSend();

        self::assertStringNotContainsString(
            'DKIM-Signature: ',
            $Mail->getSentMIMEMessage(),
            "Invalid domain {$domain} should have disabled signing"
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataDKIMDomainInvalid()
    {
        $injection = 'example.com' . "\r\n" . 'X-PHPMailer-DKIM-Probe: domain';

        return [
            'empty' => [''],
            'line breaks (header injection)' => [$injection],
            'space' => ['bad host.com'],
            'leading dot' => ['.example.com'],
            'empty label' => ['example..com'],
            'invalid IP' => ['999.1.1.1'],
        ];
    }

    /**
     * Test the DKIM selector validation rules.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::validateDKIMSelector
     *
     * @dataProvider dataDKIMSelectorValid
     *
     * @param string $selector Valid selector value.
     */
    public function testDKIMSelectorIsValid($selector)
    {
        self::assertTrue($this->validateSelector($selector), "Selector {$selector} should be valid");
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataDKIMSelectorValid()
    {
        return [
            'alpha' => ['phpmailer'],
            'alphanumeric' => ['s123'],
            'dots' => ['phpmailer.mail'],
            'hyphen' => ['php-mailer'],
            'domainkey (underscore)' => ['phpmailer._domainkey'],
            'multi-label' => ['2026-09.phpmailer._domainkey.example'],
            'single char' => ['a'],
            'single underscore' => ['_'],
        ];
    }

    /**
     * Test the DKIM selector validation rules for invalid values.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::validateDKIMSelector
     *
     * @dataProvider dataDKIMSelectorInvalid
     *
     * @param string $selector Invalid selector value.
     */
    public function testDKIMSelectorIsInvalid($selector)
    {
        self::assertFalse($this->validateSelector($selector), 'Selector should be invalid');
    }

    /**
     * Test that a non-string is rejected as a DKIM selector.
     */
    public function testDKIMSelectorIsNotAString()
    {
        self::assertFalse($this->validateSelector(null));
        self::assertFalse($this->validateSelector(1234));
    }

    /**
     * Test that UTF-8 selectors are rejected.
     *
     * `punyencodeAddress()` can only convert the domain part of an address
     * containing an @, so a selector, which contains no @, cannot be converted;
     * selectors must be supplied in their ASCII (punycode) form.
     */
    public function testDKIMSelectorUtf8IsRejected()
    {
        self::assertFalse($this->validateSelector('phpmailer.β'));
        self::assertFalse($this->validateSelector('sélecteur'));
    }

    /**
     * Test that UTF-8 selectors with a line break cannot inject headers.
     *
     * @requires extension openssl
     */
    public function testDKIMSelectorUtf8Injection()
    {
        $Mail = $this->setUpSigner();
        $Mail->DKIM_domain = 'example.com';
        // Null byte defeats mb_check_encoding, CRLF stays in the payload.
        $Mail->DKIM_selector = "php\r\nmailé\0r";
        $Mail->preSend();

        self::assertStringNotContainsString(
            'DKIM-Signature: ',
            $Mail->getSentMIMEMessage(),
            'UTF-8 injection selector should have disabled signing'
        );
    }
}
