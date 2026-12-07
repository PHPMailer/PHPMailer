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

use PHPMailer\Test\SMTPScriptedServer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test that replies sent before TLS starts are not read as part of the encrypted session.
 *
 * @covers \PHPMailer\PHPMailer\SMTP::startTLS
 */
final class SMTPStartTLSBufferTest extends TestCase
{
    /**
     * Get an SMTP instance connected to a server that gives these replies.
     *
     * @param string $replies           What the server says.
     * @param bool   $closeAfterReplies Whether the server stops sending after that.
     *
     * @return SMTPScriptedServer
     */
    private function connectedTo($replies, $closeAfterReplies = false)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $smtp = new SMTPScriptedServer();
        $smtp->Timelimit = 2;
        $smtp->replies = $replies;
        $smtp->closeAfterReplies = $closeAfterReplies;
        if (!$smtp->connect('mail.example.com')) {
            self::markTestSkipped('Could not create a socket pair');
        }

        return $smtp;
    }

    /**
     * Data that follows the reply to STARTTLS must stop the TLS upgrade.
     */
    public function testDataAfterStartTLSReplyIsRefused()
    {
        $smtp = $this->connectedTo("220 Ready to start TLS\r\n250-injected.example.com\r\n250 AUTH LOGIN\r\n");

        self::assertFalse($smtp->startTLS());
        self::assertSame('Unexpected data received before TLS negotiation', $smtp->getError()['detail']);
        self::assertFalse($smtp->connected(), 'The connection was left open');
    }

    /**
     * A reply to STARTTLS with nothing after it goes on to TLS negotiation.
     */
    public function testCleanStartTLSReplyIsAccepted()
    {
        //There is no TLS server at the other end, so closing it makes the negotiation fail straight away
        $smtp = $this->connectedTo("220 Ready to start TLS\r\n", true);

        self::assertFalse($smtp->startTLS());
        self::assertNotSame('Unexpected data received before TLS negotiation', $smtp->getError()['detail']);
    }
}
