<?php

/**
 * PHPMailer - PHP email transport unit tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @copyright 2012 - 2020 Marcus Bointon
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test\PHPMailer;

use PHPMailer\PHPMailer\SMTP;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test that EHLO extension keywords are recognised whatever their case (RFC 5321 section 2.4).
 *
 * @covers \PHPMailer\PHPMailer\SMTP::parseHelloFields
 * @covers \PHPMailer\PHPMailer\SMTP::getServerExt
 */
final class SMTPEhloKeywordCaseTest extends TestCase
{
    public function testExtensionKeywordsAreCaseInsensitive()
    {
        $smtp = new SMTPEhloParser();
        $smtp->parse(
            "250-mail.example.com Hello\r\n" .
            "250-starttls\r\n" .
            "250-Auth plain Login\r\n" .
            "250-size 10240000\r\n" .
            "250-Dsn\r\n" .
            "250 8bitmime\r\n"
        );

        self::assertTrue($smtp->getServerExt('STARTTLS'), 'STARTTLS not recognised');
        self::assertSame(['PLAIN', 'LOGIN'], $smtp->getServerExt('AUTH'), 'AUTH mechanisms not recognised');
        self::assertSame('10240000', $smtp->getServerExt('SIZE'), 'SIZE value not recognised');
        self::assertTrue($smtp->getServerExt('DSN'), 'DSN not recognised');
        self::assertTrue($smtp->getServerExt('8BITMIME'), '8BITMIME not recognised');
        self::assertSame('mail.example.com', $smtp->getServerExt('EHLO'));
    }

    public function testUppercaseKeywordsAreUnchanged()
    {
        $smtp = new SMTPEhloParser();
        $smtp->parse("250-mail.example.com\r\n250-STARTTLS\r\n250-AUTH CRAM-MD5\r\n250 SIZE\r\n");

        self::assertTrue($smtp->getServerExt('STARTTLS'));
        self::assertSame(['CRAM-MD5'], $smtp->getServerExt('AUTH'));
        self::assertSame(0, $smtp->getServerExt('SIZE'));
        self::assertFalse($smtp->getServerExt('DSN'));
    }
}

/**
 * Parses an EHLO reply without a connection.
 */
class SMTPEhloParser extends SMTP
{
    public function parse($reply)
    {
        $this->helo_rply = $reply;
        $this->parseHelloFields('EHLO');
    }
}
