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
use PHPMailer\Test\SMTPScriptedServer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test that ErrorInfo says why an SMTP connection failed after the server was reached,
 * when exceptions are not enabled.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::smtpConnect
 * @covers \PHPMailer\PHPMailer\SMTP::connect
 * @covers \PHPMailer\PHPMailer\SMTP::sendCommand
 */
final class SMTPConnectFailureReasonTest extends TestCase
{
    /**
     * Get a PHPMailer instance that talks to a scripted server.
     *
     * @param string $replies Everything the server says after its greeting.
     *
     * @return array A PHPMailer instance and its SMTP instance.
     */
    private function mailerWithServer($replies)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $smtp = new SMTPScriptedServer();
        $smtp->replies = $replies;
        $smtp->Timelimit = 2;

        $mail = new PHPMailer();
        $mail->isSMTP();
        $mail->Host = 'mail.example.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'user';
        $mail->Password = 'secret';
        $mail->setFrom('from@example.com');
        $mail->addAddress('to@example.com');
        $mail->Subject = 'Test';
        $mail->Body = 'Test';
        $mail->setSMTPInstance($smtp);

        return [$mail, $smtp];
    }

    /**
     * A rejected password is reported, even though the QUIT that follows it succeeds.
     */
    public function testRejectedPasswordIsReported()
    {
        list($mail, $smtp) = $this->mailerWithServer(
            "250-mail.example.com\r\n250 AUTH LOGIN\r\n" .
            "334 VXNlcm5hbWU6\r\n" .
            "334 UGFzc3dvcmQ6\r\n" .
            "535 5.7.8 Username and Password not accepted\r\n" .
            "221 Bye\r\n"
        );

        self::assertFalse($mail->send());
        self::assertStringContainsString('Username and Password not accepted', $mail->ErrorInfo);
        self::assertStringContainsString('535', $mail->ErrorInfo);
        self::assertStringContainsString('5.7.8', $mail->ErrorInfo);
        self::assertStringContainsString("QUIT\r\n", $smtp->received(), 'The connection was not closed with QUIT');
    }

    /**
     * No QUIT is written to a connection whose TLS negotiation failed,
     * so nothing read from it afterwards can replace the reason for the failure.
     */
    public function testNoQuitAfterFailedTlsNegotiation()
    {
        if (!defined('OPENSSL_ALGO_SHA256')) {
            self::markTestSkipped('Needs the OpenSSL extension');
        }
        list($mail, $smtp) = $this->mailerWithServer(
            "250-mail.example.com\r\n250 STARTTLS\r\n" .
            "220 Ready to start TLS\r\n"
        );
        //There is no TLS server at the other end, so the negotiation fails straight away
        $smtp->closeAfterReplies = true;

        self::assertFalse($mail->send());
        self::assertStringNotContainsString('QUIT', $mail->ErrorInfo);
        self::assertStringNotContainsString('QUIT', $smtp->received(), 'QUIT was sent during TLS negotiation');
    }

    /**
     * A server that answers the greeting with 421 is shutting down, so the connection has failed.
     */
    public function testRejectedGreetingFailsTheConnection()
    {
        list($mail) = $this->mailerWithServer("421 4.3.2 Service not available\r\n");
        $mail->SMTPAuth = false;

        self::assertFalse($mail->smtpConnect());
    }

    /**
     * A server that refuses the session in its opening 554 reply is sent QUIT, and its reason is reported.
     */
    public function testRefusedSessionIsReported()
    {
        list($mail, $smtp) = $this->mailerWithServer("221 Bye\r\n");
        $smtp->greeting = "554 5.7.1 Client host [192.0.2.1] blocked using zen.spamhaus.org\r\n";

        self::assertFalse($mail->send());
        self::assertStringContainsString('Client host [192.0.2.1] blocked using zen.spamhaus.org', $mail->ErrorInfo);
        self::assertStringContainsString('554', $mail->ErrorInfo);
        self::assertStringContainsString('5.7.1', $mail->ErrorInfo);
        self::assertSame("QUIT\r\n", $smtp->received());
    }

    /**
     * A server that opens with 421 is not available, and its reason is reported.
     */
    public function testUnavailableServiceIsReported()
    {
        list($mail, $smtp) = $this->mailerWithServer('');
        $smtp->greeting = "421 4.3.2 Too many connections, try again later\r\n";

        self::assertFalse($mail->send());
        self::assertStringContainsString('Too many connections, try again later', $mail->ErrorInfo);
        self::assertStringContainsString('421', $mail->ErrorInfo);
        self::assertStringContainsString('4.3.2', $mail->ErrorInfo);
        self::assertSame('', $smtp->received());
    }

    /**
     * A server that hangs up after its 554 reply doesn't answer the QUIT, and that doesn't replace its reason.
     */
    public function testRefusalIsKeptWhenQuitIsNotAnswered()
    {
        list($mail, $smtp) = $this->mailerWithServer('');
        $smtp->greeting = "554 5.7.1 Service unavailable; client host blocked\r\n";
        $smtp->closeAfterReplies = true;

        self::assertFalse($mail->send());
        self::assertStringContainsString('client host blocked', $mail->ErrorInfo);
        self::assertStringNotContainsString('QUIT', $mail->ErrorInfo);
    }

    /**
     * An error from reading the greeting, such as a failed stream_select(), is not replaced.
     */
    public function testGreetingReadErrorIsKept()
    {
        list($mail) = $this->mailerWithServer('');
        $smtp = new SMTPUnreadableGreeting();
        $smtp->greeting = '';
        $mail->setSMTPInstance($smtp);

        self::assertFalse($mail->send());
        self::assertStringContainsString('larger value of FD_SETSIZE', $mail->ErrorInfo);
        self::assertStringNotContainsString('Server did not accept the connection', $mail->ErrorInfo);
    }
}

/**
 * A scripted server whose greeting can't be read, as when stream_select() fails.
 */
class SMTPUnreadableGreeting extends SMTPScriptedServer
{
    protected function get_lines()
    {
        $this->errorHandler(E_WARNING, 'stream_select(): You MUST recompile PHP with a larger value of FD_SETSIZE');

        return '';
    }
}
