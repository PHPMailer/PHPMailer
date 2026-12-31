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
use PHPMailer\Test\SMTPScriptedServer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test what happens when a connection kept open with SMTPKeepAlive is idle between messages.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::smtpConnect
 * @covers \PHPMailer\PHPMailer\SMTP::endedByServer
 */
final class SMTPIdleConnectionTest extends TestCase
{
    /**
     * The server's replies to a message, including the RSET that follows it.
     */
    const ACCEPTED = "250 OK\r\n250 OK\r\n354 Go ahead\r\n250 Queued\r\n250 Reset\r\n";

    /**
     * Get a PHPMailer instance that has sent one message and kept its connection open.
     *
     * @return array A PHPMailer instance and its SMTP instance.
     */
    private function mailerWithIdleConnection()
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $smtp = new SMTPScriptedServer();
        $smtp->replies = "250 mail.example.com\r\n";
        $smtp->messageReplies = [self::ACCEPTED, self::ACCEPTED];
        $smtp->Timelimit = 1;

        $mail = new PHPMailer();
        $mail->isSMTP();
        $mail->Host = 'mail.example.com';
        $mail->SMTPKeepAlive = true;
        $mail->setFrom('from@example.com');
        $mail->addAddress('to@example.com');
        $mail->Subject = 'Test';
        $mail->Body = 'Test';
        $mail->setSMTPInstance($smtp);

        self::assertTrue($mail->send(), $mail->ErrorInfo);
        self::assertStringStartsWith('EHLO ', $smtp->received());

        return [$mail, $smtp];
    }

    /**
     * A connection that is still open is used again.
     */
    public function testOpenConnectionIsReused()
    {
        list($mail, $smtp) = $this->mailerWithIdleConnection();

        self::assertFalse($smtp->endedByServer());
        self::assertTrue($mail->send(), $mail->ErrorInfo);
        self::assertStringStartsWith('MAIL FROM:', $smtp->received());
        $smtp->close();
    }

    /**
     * If the server has ended the session in the meantime, the next message is sent over a new connection.
     *
     * @dataProvider dataSessionEndedByServer
     *
     * @param string $reply What the server says before it closes the connection.
     */
    public function testNextMessageReconnectsAfterTheServerEndedTheSession($reply)
    {
        list($mail, $smtp) = $this->mailerWithIdleConnection();
        $smtp->endSession($reply);

        self::assertTrue($smtp->endedByServer());
        self::assertTrue($mail->send(), $mail->ErrorInfo);
        self::assertStringStartsWith('EHLO ', $smtp->received());
        $smtp->close();
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataSessionEndedByServer()
    {
        return [
            'With a 421 reply'   => ["421 4.4.2 mail.example.com Error: timeout exceeded\r\n"],
            'Without saying why' => [''],
        ];
    }

    /**
     * A subclass that overrides connected() and doesn't use the socket is left alone.
     */
    public function testSubclassWithItsOwnTransport()
    {
        self::assertFalse((new SMTP())->endedByServer());
    }
}
