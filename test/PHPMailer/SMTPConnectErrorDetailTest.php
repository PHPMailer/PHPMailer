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
 * Test that a failed connection reports why it failed.
 */
final class SMTPConnectErrorDetailTest extends TestCase
{
    /**
     * A refused connection keeps the underlying reason in the error detail.
     *
     * @covers \PHPMailer\PHPMailer\SMTP::connect
     * @covers \PHPMailer\PHPMailer\SMTP::getSMTPConnection
     */
    public function testFailedConnectionHasDetail()
    {
        //Find a local port that nothing listens on
        $server = stream_socket_server('tcp://127.0.0.1:0');
        if (false === $server) {
            self::markTestSkipped('Could not open a local socket');
        }
        $name = stream_socket_get_name($server, false);
        fclose($server);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $smtp = new SMTP();
        self::assertFalse($smtp->connect('127.0.0.1', $port, 2));

        $error = $smtp->getError();
        self::assertSame('Failed to connect to server', $error['error']);
        self::assertNotSame('', $error['detail'], 'The reason for the failure is missing');
        self::assertStringContainsString($error['smtp_code_ex'], $error['detail']);
    }
}
