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

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\Test\PreSendTestCase;
use PHPMailer\Test\SMTPScriptedServer;

/**
 * Test that the need for SMTPUTF8 is decided for each message.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 */
final class SMTPUTF8ReuseTest extends PreSendTestCase
{
    /**
     * A message to ASCII addresses does not need SMTPUTF8 because an earlier message on the same instance did.
     */
    public function testSMTPUTF8IsNotKeptForTheNextMessage()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $validator = PHPMailer::$validator;
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->Subject = 'Grüße';
        $this->Mail->Body = 'Test';

        self::assertTrue($this->Mail->addAddress('jörg@example.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertTrue($this->Mail->needsSMTPUTF8());
        self::assertStringContainsString('Subject: Grüße', $this->Mail->getSentMIMEMessage());

        $this->Mail->clearAllRecipients();
        self::assertTrue($this->Mail->addAddress('somebody@example.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        PHPMailer::$validator = $validator;

        self::assertFalse($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 was kept from the previous message');
        self::assertStringContainsString('Subject: =?utf-8?', $this->Mail->getSentMIMEMessage());
    }

    /**
     * With SMTPKeepAlive, the SMTPUTF8 parameter of the MAIL command follows the message, not the connection.
     *
     * @dataProvider dataSMTPUTF8FollowsTheMessageWithKeepAlive
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::smtpConnect
     *
     * @param array $recipients The recipient of each message, in order.
     * @param array $expected   The MAIL command expected for each message.
     */
    public function testSMTPUTF8FollowsTheMessageWithKeepAlive($recipients, $expected)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $validator = PHPMailer::$validator;
        $smtp = new SMTPScriptedServer();
        $smtp->Timelimit = 2;
        $smtp->replies = "250-mail.example.com\r\n250 SMTPUTF8\r\n";
        $smtp->messageReplies = array_fill(
            0,
            count($recipients),
            "250 OK\r\n250 OK\r\n354 Go ahead\r\n250 Queued\r\n250 Reset\r\n"
        );
        $this->Mail->isSMTP();
        $this->Mail->setSMTPInstance($smtp);
        $this->Mail->SMTPKeepAlive = true;
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->Subject = 'Test';
        $this->Mail->Body = 'Test';

        $sent = [];
        foreach ($recipients as $recipient) {
            $this->Mail->clearAllRecipients();
            $this->Mail->addAddress($recipient);
            $sent[] = $this->Mail->send();
        }
        PHPMailer::$validator = $validator;
        preg_match_all('/^MAIL FROM:.*(?=\r$)/m', $smtp->received(), $commands);
        $smtp->close();

        self::assertSame([true, true], $sent, $this->Mail->ErrorInfo);
        self::assertSame($expected, $commands[0]);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataSMTPUTF8FollowsTheMessageWithKeepAlive()
    {
        $from = 'MAIL FROM:<unit_test@phpmailer.example.com>';

        return [
            'Only the second message needs SMTPUTF8' => [
                ['jorg@example.com', 'jörg@example.com'],
                [$from, $from . ' SMTPUTF8'],
            ],
            'Only the first message needs SMTPUTF8' => [
                ['jörg@example.com', 'jorg@example.com'],
                [$from . ' SMTPUTF8', $from],
            ],
        ];
    }
}
