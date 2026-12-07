<?php

/**
 * PHPMailer - SMTPUTF8 state tests.
 * PHP version 5.5.
 *
 * @license https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test\PHPMailer;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\DSNConfigurator;
use PHPMailer\Test\TestCase;

/**
 * @covers \PHPMailer\PHPMailer\PHPMailer::needsSMTPUTF8
 */
final class SMTPUTF8StateTest extends TestCase
{
    private function newMailer()
    {
        PHPMailer::$validator = 'eai';
        $mail = new PHPMailer();
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Body = 'Test';
        $mail->setFrom('sender@example.com');
        $mail->addAddress('recipient@example.com');

        return $mail;
    }

    public function testStateIsProtectedAndCannotBeSetThroughSet()
    {
        $property = new \ReflectionProperty(PHPMailer::class, 'UseSMTPUTF8');
        self::assertTrue($property->isProtected());
        $mail = $this->newMailer();
        self::assertFalse($mail->set('UseSMTPUTF8', true));
        self::assertSame('Cannot set or reset variable: UseSMTPUTF8', $mail->ErrorInfo);
        self::assertFalse($mail->needsSMTPUTF8());
        self::assertTrue($mail->set('Subject', 'test'));
    }

    public function testDsnCannotSetSMTPUTF8()
    {
        $this->expectException(\PHPMailer\PHPMailer\Exception::class);
        $this->expectExceptionMessage('Unknown option: "UseSMTPUTF8"');
        $configurator = new DSNConfigurator();
        $configurator->configure($this->newMailer(), 'smtp://localhost?UseSMTPUTF8=1');
    }

    /**
     * @dataProvider unicodeAddressKinds
     *
     * @param string $kind Address kind
     */
    public function testDetectsEachAddressKind($kind)
    {
        $mail = $this->newMailer();
        $address = "\xC3\xBCser@example.com";
        switch ($kind) {
            case 'to':
                $mail->addAddress($address);
                break;
            case 'cc':
                $mail->addCC($address);
                break;
            case 'bcc':
                $mail->addBCC($address);
                break;
            case 'reply':
                $mail->addReplyTo($address);
                break;
            default:
                $mail->{$kind} = $address;
        }
        self::assertFalse($mail->needsSMTPUTF8());
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
    }

    public static function unicodeAddressKinds()
    {
        return [
            ['to'], ['cc'], ['bcc'], ['reply'],
            ['From'], ['Sender'], ['ConfirmReadingTo'],
        ];
    }

    public function testRecalculationAndFailedPreparation()
    {
        $mail = $this->newMailer();
        $mail->addReplyTo("\xC3\xBCser@example.com");
        self::assertTrue($mail->preSend());
        self::assertTrue($mail->needsSMTPUTF8());
        $mail->clearAllRecipients();
        $mail->addAddress('recipient@example.com');
        self::assertTrue($mail->preSend());
        self::assertTrue($mail->needsSMTPUTF8(), 'Reply-To survives clearAllRecipients');
        $mail->clearReplyTos();
        self::assertTrue($mail->needsSMTPUTF8(), 'Detection changes only on preparation');
        self::assertTrue($mail->preSend());
        self::assertFalse($mail->needsSMTPUTF8());
        $mail->addAddress("\xC3\xBCser@example.com");
        $mail->Body = '';
        self::assertFalse($mail->preSend());
        self::assertTrue($mail->needsSMTPUTF8(), 'Failed preparation still updates detection');
        $mail->clearAllRecipients();
        self::assertFalse($mail->preSend());
        self::assertFalse($mail->needsSMTPUTF8());
    }

    public function testCharsetGate()
    {
        $mail = $this->newMailer();
        $mail->addAddress("\xC3\xBCser@example.com");
        self::assertTrue($mail->preSend());
        $mail->CharSet = PHPMailer::CHARSET_ISO88591;
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertFalse($mail->needsSMTPUTF8());
    }

    public function testQueuedIdnsArePreparedAgainWithoutDuplicates()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $mail = $this->newMailer();
        $domain = "user@caf\xC3\xA9.example";
        $unicode = "\xC3\xBCser@caf\xC3\xA9.example";
        self::assertTrue($mail->addAddress($domain));
        self::assertTrue($mail->addReplyTo($domain));
        self::assertTrue($mail->addCC($unicode));
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
        self::assertSame($domain, $mail->getToAddresses()[1][0]);
        $mail->clearCCs();
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertFalse($mail->needsSMTPUTF8());
        self::assertSame('user@xn--caf-dma.example', $mail->getToAddresses()[1][0]);
        self::assertSame('user@xn--caf-dma.example', $mail->getReplyToAddresses()[0][0]);
        self::assertCount(2, $mail->getToAddresses());
        self::assertCount(1, $mail->getReplyToAddresses());
        self::assertTrue($mail->addCC("\xC3\xBCser@example.com"));
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
        self::assertSame($domain, $mail->getToAddresses()[1][0]);
        self::assertCount(2, $mail->getToAddresses());
    }

    /**
     * @dataProvider queuedAddressKinds
     *
     * @param string $kind Address kind
     */
    public function testQueuedUnicodeLocalPartEnablesSMTPUTF8($kind)
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $mail = $this->newMailer();
        $address = "\xC3\xBCser@caf\xC3\xA9.example";
        if ($kind === 'to') {
            self::assertTrue($mail->addAddress($address));
        } else {
            self::assertTrue($mail->addReplyTo($address));
        }
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
        if ($kind === 'to') {
            $mail->clearAddresses();
        } else {
            $mail->clearReplyTos();
        }
        $mail->addAddress('recipient@example.com');
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertFalse($mail->needsSMTPUTF8());
    }

    public static function queuedAddressKinds()
    {
        return [['to'], ['reply']];
    }

    /**
     * @dataProvider queuedRecipientKinds
     *
     * @param string $kind Address kind
     */
    public function testQueuedUtf8LocalPartIsDetectedBeforeIdnsArePrepared($kind)
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        PHPMailer::$validator = 'php';
        $mail = new PHPMailer();
        $mail->Body = 'Test';
        $mail->setFrom('sender@example.com');
        $idn = "user@caf\xC3\xA9.example";
        $unicode = "\xC3\xBCser@caf\xC3\xA9.example";
        self::assertTrue($mail->addAddress($idn));
        self::assertSame(PHPMailer::CHARSET_ISO88591, $mail->CharSet);
        self::assertSame('php', PHPMailer::$validator);

        switch ($kind) {
            case 'to':
                $added = $mail->addAddress($unicode);
                break;
            case 'cc':
                $added = $mail->addCC($unicode);
                break;
            case 'bcc':
                $added = $mail->addBCC($unicode);
                break;
            default:
                $added = $mail->addReplyTo($unicode);
        }
        self::assertTrue($added);
        self::assertSame(PHPMailer::CHARSET_UTF8, $mail->CharSet);
        self::assertSame('eai', PHPMailer::$validator);
        self::assertFalse($mail->needsSMTPUTF8());
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
        self::assertSame($idn, $mail->getToAddresses()[0][0]);
        $addresses = [
            'to' => $mail->getToAddresses(),
            'cc' => $mail->getCcAddresses(),
            'bcc' => $mail->getBccAddresses(),
            'reply' => $mail->getReplyToAddresses(),
        ];
        $index = $kind === 'to' ? 1 : 0;
        self::assertSame($unicode, $addresses[$kind][$index][0]);
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->needsSMTPUTF8());
    }

    public static function queuedRecipientKinds()
    {
        return [['to'], ['cc'], ['bcc'], ['reply']];
    }

    public function testQueuedIdnDoesNotOverrideExplicitValidatorOrLaterCharsetChange()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $mail = new PHPMailer();
        PHPMailer::$validator = 'eai';
        self::assertTrue($mail->addAddress("\xC3\xBCser@caf\xC3\xA9.example"));
        self::assertSame(PHPMailer::CHARSET_ISO88591, $mail->CharSet);
        PHPMailer::$validator = 'php';
        $mail = new PHPMailer();
        $mail->Body = 'Test';
        self::assertTrue($mail->addAddress("\xC3\xBCser@caf\xC3\xA9.example"));
        self::assertSame(PHPMailer::CHARSET_UTF8, $mail->CharSet);
        $mail->CharSet = PHPMailer::CHARSET_ISO88591;
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertFalse($mail->needsSMTPUTF8());
    }

    public function testQueuedUtf8LocalPartIsUsedInSmtpEnvelope()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        PHPMailer::$validator = 'php';
        $mail = new PHPMailer();
        $mail->Body = 'Test';
        $mail->setFrom('sender@example.com');
        $idn = "user@caf\xC3\xA9.example";
        $unicode = "\xC3\xBCser@caf\xC3\xA9.example";
        self::assertTrue($mail->addAddress($idn));
        self::assertTrue($mail->addAddress($unicode));
        $smtp = new SMTPUTF8StateTestSMTP();
        $mail->isSMTP();
        $mail->SMTPKeepAlive = true;
        $mail->setSMTPInstance($smtp);
        self::assertTrue($mail->send(), $mail->ErrorInfo);
        self::assertSame(['MAIL FROM:<sender@example.com> SMTPUTF8'], $smtp->commands);
        self::assertSame([$idn, $unicode], $smtp->recipients);
    }

    public function testQueuedIdnDoesNotDuplicateAnExistingPunycodeAddress()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $mail = $this->newMailer();
        self::assertTrue($mail->addAddress('user@xn--caf-dma.example', 'Existing'));
        self::assertTrue($mail->addAddress("user@caf\xC3\xA9.example", 'Queued'));
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertCount(2, $mail->getToAddresses());
        self::assertSame(['user@xn--caf-dma.example', 'Existing'], $mail->getToAddresses()[1]);
    }

    public function testRepeatedPreparationPreservesRecipientOrder()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $mail = $this->newMailer();
        $mail->addAddress("first@caf\xC3\xA9.example");
        $mail->addAddress("second@caf\xC3\xA9.example");
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        $mail->addAddress('last@example.com');
        self::assertTrue($mail->preSend(), $mail->ErrorInfo);
        self::assertSame([
            ['recipient@example.com', ''],
            ['first@xn--caf-dma.example', ''],
            ['second@xn--caf-dma.example', ''],
            ['last@example.com', ''],
        ], $mail->getToAddresses());
    }

    public function testReusedSmtpConnectionUpdatesMailFrom()
    {
        $mail = $this->newMailer();
        $smtp = new SMTPUTF8StateTestSMTP();
        $mail->isSMTP();
        $mail->SMTPKeepAlive = true;
        $mail->setSMTPInstance($smtp);
        self::assertTrue($mail->smtpConnect());
        self::assertTrue($mail->send(), $mail->ErrorInfo);
        $mail->addAddress("\xC3\xBCser@example.com");
        self::assertTrue($mail->send(), $mail->ErrorInfo);
        $mail->clearAllRecipients();
        $mail->addAddress('recipient@example.com');
        self::assertTrue($mail->send(), $mail->ErrorInfo);
        self::assertSame([
            'MAIL FROM:<sender@example.com>',
            'MAIL FROM:<sender@example.com> SMTPUTF8',
            'MAIL FROM:<sender@example.com>',
        ], $smtp->commands);
        $smtp->supportsSMTPUTF8 = false;
        $mail->addAddress("\xC3\xBCser@example.com");
        self::assertFalse($mail->send());
        self::assertCount(3, $smtp->commands);
        self::assertNotSame('', $mail->ErrorInfo);
    }
}

class SMTPUTF8StateTestSMTP extends SMTP
{
    public $commands = [];
    public $recipients = [];
    public $supportsSMTPUTF8 = true;

    public function connected()
    {
        return true;
    }

    public function getServerExt($name)
    {
        return $name === 'SMTPUTF8' && $this->supportsSMTPUTF8;
    }

    protected function sendCommand($command, $commandstring, $expect)
    {
        $this->commands[] = $commandstring;

        return true;
    }

    public function recipient($address, $dsn = '')
    {
        $this->recipients[] = $address;

        return true;
    }

    public function data($msg_data)
    {
        return true;
    }

    public function reset()
    {
        return true;
    }
}
