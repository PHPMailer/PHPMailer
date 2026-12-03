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

use PHPMailer\PHPMailer\SMTP;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test that replies sent before TLS starts are not read as part of the encrypted session.
 *
 * @covers \PHPMailer\PHPMailer\SMTP::startTLS
 */
final class SMTPStartTLSBufferTest extends TestCase
{
    /**
     * Get an SMTP instance connected to one end of a socket pair, and the other end.
     *
     * @return array An SMTP instance and the stream that plays the server.
     */
    private function connectedPair()
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if (false === $pair) {
            self::markTestSkipped('Could not create a socket pair');
        }
        $smtp = new SMTP();
        $smtp->Timelimit = 2;
        $property = new \ReflectionProperty($smtp, 'smtp_conn');
        if (\PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $property->setValue($smtp, $pair[0]);

        return [$smtp, $pair[1]];
    }

    /**
     * Data that follows the reply to STARTTLS must stop the TLS upgrade.
     */
    public function testDataAfterStartTLSReplyIsRefused()
    {
        list($smtp, $server) = $this->connectedPair();
        fwrite($server, "220 Ready to start TLS\r\n250-injected.example.com\r\n250 AUTH LOGIN\r\n");

        self::assertFalse($smtp->startTLS());
        self::assertSame('Unexpected data received before TLS negotiation', $smtp->getError()['detail']);
        self::assertFalse($smtp->connected(), 'The connection was left open');
        fclose($server);
    }

    /**
     * A reply to STARTTLS with nothing after it goes on to TLS negotiation.
     */
    public function testCleanStartTLSReplyIsAccepted()
    {
        list($smtp, $server) = $this->connectedPair();
        fwrite($server, "220 Ready to start TLS\r\n");
        //There is no TLS server at the other end, so closing it makes the negotiation fail straight away
        stream_socket_shutdown($server, STREAM_SHUT_WR);

        self::assertFalse($smtp->startTLS());
        self::assertNotSame('Unexpected data received before TLS negotiation', $smtp->getError()['detail']);
        fclose($server);
    }
}
