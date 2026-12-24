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

namespace PHPMailer\Test\PHPMailer;

use PHPMailer\PHPMailer\DSNConfigurator;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\Test\TestCase;

/**
 * Test configuring with DSN.
 *
 * @covers \PHPMailer\PHPMailer\DSNConfigurator
 */
final class DSNConfiguratorTest extends TestCase
{
    /**
     * Test throwing exception if DSN is invalid.
     */
    public function testInvalidDSN()
    {
        $configurator = new DSNConfigurator();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Malformed DSN');

        $configurator->configure($this->Mail, 'localhost');
    }

    /**
     * Test throwing exception if DSN scheme is invalid.
     */
    public function testInvalidScheme()
    {
        $configurator = new DSNConfigurator();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid scheme: "ftp".');

        $configurator->configure($this->Mail, 'ftp://localhost');
    }

    /**
     * Test configuring mail.
     */
    public function testConfigureMail()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'mail://localhost');

        self::assertEquals('mail', $this->Mail->Mailer);
    }

    /**
     * Test configuring sendmail.
     */
    public function testConfigureSendmail()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'sendmail://localhost');

        self::assertEquals('sendmail', $this->Mail->Mailer);
    }

    /**
     * Test configuring qmail.
     */
    public function testConfigureQmail()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'qmail://localhost');

        self::assertEquals('qmail', $this->Mail->Mailer);
    }

    /**
     * Test configuring SMTP without authentication.
     */
    public function testConfigureSmtpWithoutAuthentication()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtp://localhost');

        self::assertEquals('smtp', $this->Mail->Mailer);
        self::assertEquals('localhost', $this->Mail->Host);
        self::assertFalse($this->Mail->SMTPAuth);
    }

    /**
     * Test configuring SMTP with authentication.
     */
    public function testConfigureSmtpWithAuthentication()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtp://user:pass@remotehost');

        self::assertEquals('smtp', $this->Mail->Mailer);
        self::assertEquals('remotehost', $this->Mail->Host);

        self::assertTrue($this->Mail->SMTPAuth);
        self::assertEquals('user', $this->Mail->Username);
        self::assertEquals('pass', $this->Mail->Password);
    }

    /**
     * Test configuring SMTP without port.
     */
    public function testConfigureSmtpWithoutPort()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtp://localhost');

        self::assertEquals('smtp', $this->Mail->Mailer);
        self::assertEquals('localhost', $this->Mail->Host);
        self::assertEquals(SMTP::DEFAULT_PORT, $this->Mail->Port);
    }

    /**
     * Test configuring SMTP with port.
     */
    public function testConfigureSmtpWitPort()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtp://localhost:2525');

        self::assertEquals('smtp', $this->Mail->Mailer);
        self::assertEquals('localhost', $this->Mail->Host);
        self::assertEquals(2525, $this->Mail->Port);
    }

    /**
     * Test configuring SMTPs without port.
     */
    public function testConfigureSmtpsWithoutPort()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtps://user:pass@remotehost');

        self::assertEquals('smtp', $this->Mail->Mailer);
        self::assertEquals(PHPMailer::ENCRYPTION_SMTPS, $this->Mail->SMTPSecure);

        self::assertEquals('remotehost', $this->Mail->Host);
        self::assertEquals(SMTP::DEFAULT_SECURE_PORT, $this->Mail->Port);

        self::assertTrue($this->Mail->SMTPAuth);
        self::assertEquals('user', $this->Mail->Username);
        self::assertEquals('pass', $this->Mail->Password);
    }

    /**
     * Test configuring SMTPs with port.
     */
    public function testConfigureWithUnknownOption()
    {
        $configurator = new DSNConfigurator();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Unknown option: "UnknownOption".');

        $configurator->configure($this->Mail, 'mail://localhost?UnknownOption=Value');
    }

    /**
     * Test configuring options with query sting.
     */
    public function testConfigureWithOptions()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure(
            $this->Mail,
            'sendmail://localhost?Sendmail=/usr/local/bin/sendmail&AllowEmpty=1&WordWrap=78'
        );

        self::assertEquals('sendmail', $this->Mail->Mailer);
        self::assertEquals('/usr/local/bin/sendmail', $this->Mail->Sendmail);
        self::assertEquals(true, $this->Mail->AllowEmpty);
        self::assertEquals(78, $this->Mail->WordWrap);
    }

    public function testShortcut()
    {
        $mailer = DSNConfigurator::mailer('smtps://user@gmail.com:secret@smtp.gmail.com?SMTPDebug=3&Timeout=1000');

        self::assertEquals('smtp', $mailer->Mailer);
        self::assertEquals(PHPMailer::ENCRYPTION_SMTPS, $mailer->SMTPSecure);

        self::assertEquals('smtp.gmail.com', $mailer->Host);
        self::assertEquals(SMTP::DEFAULT_SECURE_PORT, $mailer->Port);

        self::assertTrue($mailer->SMTPAuth);
        self::assertEquals('user@gmail.com', $mailer->Username);
        self::assertEquals('secret', $mailer->Password);

        self::assertEquals(3, $mailer->SMTPDebug);
        self::assertEquals(1000, $mailer->Timeout);
    }

    /**
     * Test that percent-encoded credentials are decoded.
     */
    public function testConfigureSMTPDecodesCredentials()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtp://us%40er:p%40ss%3Aw%2Frd@localhost');

        self::assertSame('us@er', $this->Mail->Username);
        self::assertSame('p@ss:w/rd', $this->Mail->Password);
    }

    /**
     * Test that boolean options honour textual false values.
     */
    public function testBooleanOptionsParsing()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure(
            $this->Mail,
            'smtp://localhost?SMTPKeepAlive=false&SMTPAutoTLS=0&SingleTo=off&AllowEmpty=true&do_verp=1'
        );

        self::assertFalse($this->Mail->SMTPKeepAlive);
        self::assertFalse($this->Mail->SMTPAutoTLS);
        self::assertFalse($this->Mail->SingleTo);
        self::assertTrue($this->Mail->AllowEmpty);
        self::assertTrue($this->Mail->do_verp);
    }

    /**
     * Test that an invalid value for a boolean option is rejected instead of silently becoming false,
     * also when the PHPMailer instance doesn't throw exceptions itself, like the other DSN errors.
     *
     * @dataProvider dataInvalidBooleanOption
     *
     * @param bool $exceptions Whether the PHPMailer instance throws exceptions.
     */
    public function testInvalidBooleanOptionValue($exceptions)
    {
        $configurator = new DSNConfigurator();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid value for option "SMTPKeepAlive": "ture"');

        $configurator->configure(new PHPMailer($exceptions), 'smtp://localhost?SMTPKeepAlive=ture');
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataInvalidBooleanOption()
    {
        return [
            'With exceptions'    => [true],
            'Without exceptions' => [false],
        ];
    }

    /**
     * Test that every textual boolean value is accepted, case-insensitively.
     */
    public function testBooleanOptionTextualValues()
    {
        $configurator = new DSNConfigurator();

        $configurator->configure(
            $this->Mail,
            'smtp://localhost?SMTPKeepAlive=Yes&SMTPAutoTLS=OFF&SingleTo=on&AllowEmpty=no&do_verp='
        );

        self::assertTrue($this->Mail->SMTPKeepAlive);
        self::assertFalse($this->Mail->SMTPAutoTLS);
        self::assertTrue($this->Mail->SingleTo);
        self::assertFalse($this->Mail->AllowEmpty);
        self::assertFalse($this->Mail->do_verp);
    }

    /**
     * The options DSNConfigurator parses as booleans.
     *
     * Listed by hand rather than derived from PHPMailer's property defaults, so that an
     * option stays tested whatever its default value is.
     *
     * @var string[]
     */
    private static $booleanOptions = [
        'AllowEmpty',
        'DKIM_copyHeaderFields',
        'SMTPAutoTLS',
        'SMTPKeepAlive',
        'SingleTo',
        'UseSendmailOptions',
        'do_verp',
    ];

    /**
     * Test the value spellings a boolean option accepts.
     *
     * @dataProvider dataBooleanOptionValues
     *
     * @param string $value    Value as it appears in the DSN.
     * @param bool   $expected Expected parsed value.
     */
    public function testBooleanOptionValueSpellings($value, $expected)
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtp://localhost?SMTPKeepAlive=' . $value);

        self::assertSame($expected, $this->Mail->SMTPKeepAlive);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataBooleanOptionValues()
    {
        return [
            'true'        => ['true', true],
            'TRUE'        => ['TRUE', true],
            'True'        => ['True', true],
            'on'          => ['on', true],
            'yes'         => ['yes', true],
            '1'           => ['1', true],
            'false'       => ['false', false],
            'FALSE'       => ['FALSE', false],
            'False'       => ['False', false],
            'off'         => ['off', false],
            'no'          => ['no', false],
            '0'           => ['0', false],
            'empty value' => ['', false],
        ];
    }

    /**
     * Test that each boolean option is parsed as a boolean, in both directions.
     *
     * @dataProvider dataBooleanOptions
     *
     * @param string $option Name of an option parsed as a boolean.
     */
    public function testEachBooleanOptionIsParsedAsBoolean($option)
    {
        $configurator = new DSNConfigurator();

        $values = [
            'false' => false,
            'no' => false,
            '0' => false,
            'true' => true,
            'on' => true,
            '1' => true,
        ];

        foreach ($values as $value => $expected) {
            $mailer = new PHPMailer();
            $configurator->configure($mailer, 'smtp://localhost?' . $option . '=' . $value);

            self::assertSame($expected, $mailer->$option, $option . '=' . $value . ' was not parsed as a boolean');
        }
    }

    /**
     * Test that each boolean option rejects a value which is not a boolean.
     *
     * @dataProvider dataBooleanOptions
     *
     * @param string $option Name of an option parsed as a boolean.
     */
    public function testEachBooleanOptionRejectsANonBooleanValue($option)
    {
        $configurator = new DSNConfigurator();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid value for option "' . $option . '": "ture"');

        $configurator->configure($this->Mail, 'smtp://localhost?' . $option . '=ture');
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataBooleanOptions()
    {
        $data = [];
        foreach (self::$booleanOptions as $option) {
            $data[$option] = [$option];
        }

        return $data;
    }

    /**
     * Test that each integer option is set as an integer.
     *
     * @dataProvider dataIntegerOptions
     *
     * @param string $option Name of an option parsed as an integer.
     */
    public function testEachIntegerOptionIsParsedAsInteger($option)
    {
        $configurator = new DSNConfigurator();

        $configurator->configure($this->Mail, 'smtp://localhost?' . $option . '=30');

        self::assertSame(30, $this->Mail->$option, $option . '=30 was not parsed as an integer');
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataIntegerOptions()
    {
        return [
            'Priority'  => ['Priority'],
            'SMTPDebug' => ['SMTPDebug'],
            'Timeout'   => ['Timeout'],
            'WordWrap'  => ['WordWrap'],
        ];
    }

    /**
     * Test that properties PHPMailer manages itself can't be set from a DSN.
     *
     * @dataProvider dataOptionsNotSettableFromDSN
     *
     * @param string $option Name of the property.
     * @param string $value  Value as it appears in the DSN.
     */
    public function testOptionNotSettableFromDSN($option, $value)
    {
        $configurator = new DSNConfigurator();

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Unknown option: "' . $option . '".');

        $configurator->configure($this->Mail, 'smtp://localhost?' . $option . '=' . $value);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataOptionsNotSettableFromDSN()
    {
        return [
            'UseSMTPUTF8=true'  => ['UseSMTPUTF8', 'true'],
            'UseSMTPUTF8=false' => ['UseSMTPUTF8', 'false'],
            'SMTPAuth=true'     => ['SMTPAuth', 'true'],
            'ErrorInfo'         => ['ErrorInfo', 'x'],
        ];
    }
}
