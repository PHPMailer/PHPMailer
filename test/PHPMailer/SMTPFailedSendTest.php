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

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\Test\SMTPScriptedServer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test what happens to the SMTP connection when the server refuses a message.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::postSend
 */
final class SMTPFailedSendTest extends TestCase
{
    /**
     * The server's side of a conversation in which it accepts a message.
     */
    const ACCEPTED = "250 mail.example.com\r\n250 OK\r\n250 OK\r\n354 Go ahead\r\n250 Queued\r\n221 Bye\r\n";

    /**
     * Get a PHPMailer instance that talks to a scripted server.
     *
     * @param string $replies    Everything the server says after its greeting.
     * @param bool   $exceptions Whether PHPMailer should throw exceptions.
     *
     * @return array A PHPMailer instance and its SMTP instance.
     */
    private function mailerWithServer($replies, $exceptions = false)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $smtp = new SMTPScriptedServer();
        $smtp->replies = $replies;
        $smtp->Timelimit = 1;

        $mail = new PHPMailer($exceptions);
        $mail->isSMTP();
        $mail->Host = 'mail.example.com';
        $mail->setFrom('from@example.com');
        $mail->addAddress('to@example.com');
        $mail->Subject = 'Test';
        $mail->Body = 'Test';
        $mail->setSMTPInstance($smtp);

        return [$mail, $smtp];
    }

    /**
     * Without keepalive, a refused message doesn't leave its connection open for the next message.
     *
     * @dataProvider dataRefusedMessage
     *
     * @param string $replies The server's replies to the refused message.
     */
    public function testNextMessageUsesANewConnection($replies)
    {
        list($mail, $smtp) = $this->mailerWithServer($replies);

        self::assertFalse($mail->send());
        self::assertFalse($smtp->connected(), 'The connection was left open');
        self::assertStringContainsString('Refused', $mail->ErrorInfo);
        self::assertStringContainsString('Refused', $smtp->getError()['detail']);
        self::assertStringContainsString('Refused', $smtp->getLastReply());

        //These are only used for a new connection
        $smtp->replies = self::ACCEPTED;
        self::assertTrue($mail->send(), $mail->ErrorInfo);
        self::assertStringStartsWith('EHLO ', $smtp->received());
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataRefusedMessage()
    {
        return [
            'MAIL FROM refused' => [
                "250 mail.example.com\r\n550 5.4.5 Refused\r\n221 Bye\r\n",
            ],
            'DATA refused' => [
                "250 mail.example.com\r\n250 OK\r\n250 OK\r\n451 4.7.1 Refused\r\n",
            ],
            'Message refused after DATA' => [
                "250 mail.example.com\r\n250 OK\r\n250 OK\r\n354 Go ahead\r\n550 5.4.5 Refused\r\n221 Bye\r\n",
            ],
        ];
    }

    /**
     * A connection lost before the first RCPT reply leaves no server text to separate the addresses.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::smtpSend
     */
    public function testFailedRecipientsAreSeparatedWithoutReplies()
    {
        list($mail, $smtp) = $this->mailerWithServer("250 mail.example.com\r\n250 OK\r\n");
        $smtp->closeAfterReplies = true;
        $mail->addAddress('other@example.com');

        self::assertFalse($mail->send());
        self::assertStringContainsString("to@example.com\r\nother@example.com", $mail->ErrorInfo);
    }

    /**
     * A complete RCPT reply already ends with a line break.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::smtpSend
     */
    public function testFailedRecipientsKeepASingleLineBreakBetweenReplies()
    {
        list($mail) = $this->mailerWithServer(
            "250 mail.example.com\r\n250 OK\r\n550 Unknown user\r\n550 Mailbox unavailable\r\n221 Bye\r\n"
        );
        $mail->addAddress('other@example.com');

        self::assertFalse($mail->send());
        self::assertStringContainsString(
            "to@example.com: Unknown user\r\nother@example.com: Mailbox unavailable",
            $mail->ErrorInfo
        );
    }

    /**
     * With keepalive, the connection stays open and the transaction is reset.
     */
    public function testKeepAliveConnectionIsReset()
    {
        list($mail, $smtp) = $this->mailerWithServer(
            "250 mail.example.com\r\n250 OK\r\n250 OK\r\n451 4.7.1 Refused\r\n250 Reset\r\n"
        );
        $mail->SMTPKeepAlive = true;

        self::assertFalse($mail->send());
        self::assertTrue($smtp->connected(), 'The connection was closed');
        self::assertStringEndsWith("DATA\r\nRSET\r\n", $smtp->received());
    }

    /**
     * A server that closes the connection after refusing a message can't reply to QUIT,
     * which must not replace the reason for the failure.
     */
    public function testReasonIsKeptWhenQuitFails()
    {
        list($mail, $smtp) = $this->mailerWithServer(
            "250 mail.example.com\r\n250 OK\r\n250 OK\r\n354 Go ahead\r\n421 4.7.0 Too many messages\r\n",
            true
        );
        $smtp->closeAfterReplies = true;

        try {
            $mail->send();
            self::fail('The refused message did not throw an exception');
        } catch (Exception $e) {
            self::assertFalse($smtp->connected(), 'The connection was left open');
        }
        self::assertStringContainsString('Too many messages', $mail->ErrorInfo);
        self::assertStringNotContainsString('QUIT', $mail->ErrorInfo);
        $error = $smtp->getError();
        self::assertSame(421, $error['smtp_code']);
    }

    /**
     * A server that has stopped replying is not made to time out a second time by a QUIT.
     */
    public function testNoQuitWhenTheServerStoppedReplying()
    {
        list($mail, $smtp) = $this->mailerWithServer("250 mail.example.com\r\n");

        self::assertFalse($mail->send());
        self::assertFalse($smtp->connected(), 'The connection was left open');
        self::assertStringEndsWith("MAIL FROM:<from@example.com>\r\n", $smtp->received());
    }

    /**
     * When the server stops reading part way through a message, the message is not completed,
     * as the server would then accept it with a part missing.
     *
     * @dataProvider dataIncompleteMessage
     *
     * @param string $reply  What the server says before it stops reading, if anything.
     * @param string $detail The expected error detail.
     * @param mixed  $code   The expected SMTP code.
     *
     * @covers \PHPMailer\PHPMailer\SMTP::data
     */
    public function testIncompleteMessageIsNotCompleted($reply, $detail, $code)
    {
        list($mail, $smtp) = $this->mailerWithServer(
            "250 mail.example.com\r\n250 OK\r\n250 OK\r\n354 Go ahead\r\n"
        );
        $smtp->dataReply = $reply;
        //The connection must be closed even with keepalive
        $mail->SMTPKeepAlive = true;
        //More than fits in the socket's buffers
        $mail->Body = str_repeat(str_repeat('a', 70) . "\r\n", 3000);
        $mail->Timeout = 1;

        self::assertFalse($mail->send());
        self::assertFalse($smtp->connected(), 'The connection was left open');
        self::assertStringEndsNotWith("\r\n.\r\n", $smtp->received());
        $error = $smtp->getError();
        self::assertSame('Message data could not be sent completely', $error['error']);
        self::assertStringContainsString($detail, $error['detail']);
        self::assertSame($code, $error['smtp_code']);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataIncompleteMessage()
    {
        return [
            'No reply' => ['', '', ''],
            'Refused' => ["552 5.3.4 Message too big\r\n", 'Message too big', 552],
        ];
    }
}
