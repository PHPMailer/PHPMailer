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
use PHPMailer\PHPMailer\SMTP;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test that ErrorInfo says why an SMTP connection failed after the server was reached,
 * when exceptions are not enabled.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::smtpConnect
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
}

/**
 * An SMTP client connected to one end of a socket pair, with the server's replies already waiting for it.
 */
class SMTPScriptedServer extends SMTP
{
    /**
     * @var string Everything the server says after its greeting.
     */
    public $replies = '';

    /**
     * @var bool Whether the server stops sending once it has given its replies.
     */
    public $closeAfterReplies = false;

    /**
     * @var resource The server's end of the socket pair.
     */
    private $server;

    public function connect($host, $port = null, $timeout = 30, $options = [])
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->smtp_conn = $pair[0];
        $this->server = $pair[1];
        fwrite($this->server, $this->replies);
        if ($this->closeAfterReplies) {
            stream_socket_shutdown($this->server, STREAM_SHUT_WR);
        }

        return true;
    }

    /**
     * Get everything the client has sent so far.
     *
     * @return string
     */
    public function received()
    {
        stream_set_blocking($this->server, false);

        return (string) stream_get_contents($this->server);
    }
}
