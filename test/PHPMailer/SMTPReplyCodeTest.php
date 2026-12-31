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
 * Test how the status codes in a server reply are split from its text.
 *
 * @covers \PHPMailer\PHPMailer\SMTP::sendCommand
 */
final class SMTPReplyCodeTest extends TestCase
{
    /**
     * A failed command reports the status code, the enhanced status code and the text separately.
     *
     * @dataProvider dataReplies
     *
     * @param string $reply   The reply the server gives.
     * @param string $code_ex The enhanced status code expected in the error.
     * @param string $detail  The text expected in the error.
     */
    public function testReplyIsSplitIntoCodesAndText($reply, $code_ex, $detail)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $smtp = new SMTPScriptedServer();
        $smtp->Timelimit = 2;
        $smtp->replies = $reply;
        if (!$smtp->connect('mail.example.com')) {
            self::markTestSkipped('Could not create a socket pair');
        }

        self::assertFalse($smtp->mail('sender@example.com'));
        $error = $smtp->getError();
        self::assertSame((int) substr($reply, 0, 3), $error['smtp_code']);
        self::assertSame($code_ex, (string) $error['smtp_code_ex']);
        self::assertSame($detail, $error['detail']);
    }

    /**
     * A long reply line is read up to its end, so the next command gets its own reply.
     *
     * @dataProvider dataReplyLengths
     *
     * @param int $length The length of the reply line, including its line break.
     */
    public function testLongReplyIsReadCompletely($length)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $detail = str_repeat('x', $length - 6) . "\r\n";
        $smtp = new SMTPScriptedServer();
        $smtp->Timelimit = 2;
        $smtp->replies = '550 ' . $detail . "250 Reset OK\r\n";
        if (!$smtp->connect('mail.example.com')) {
            self::markTestSkipped('Could not create a socket pair');
        }

        self::assertFalse($smtp->mail('sender@example.com'));
        self::assertSame($detail, $smtp->getError()['detail']);
        self::assertTrue($smtp->reset());
        self::assertSame("250 Reset OK\r\n", $smtp->getLastReply());
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataReplyLengths()
    {
        return [
            'Below the limit in RFC 5321' => [511],
            'At the limit in RFC 5321'    => [512],
            'Above the limit in RFC 5321' => [2000],
        ];
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataReplies()
    {
        return [
            'No enhanced status code' => [
                "550 Mailbox unavailable\r\n",
                '',
                "Mailbox unavailable\r\n",
            ],
            'Enhanced status code' => [
                "550 5.7.1 Relaying denied\r\n",
                '5.7.1',
                "Relaying denied\r\n",
            ],
            'Enhanced status code with a three-digit detail' => [
                "550 5.7.708 Service unavailable. Access denied, traffic not accepted from this IP.\r\n",
                '5.7.708',
                "Service unavailable. Access denied, traffic not accepted from this IP.\r\n",
            ],
            'Several lines' => [
                "550-5.7.26 This mail is unauthenticated\r\n550 5.7.26 and has been blocked\r\n",
                '5.7.26',
                "This mail is unauthenticated\r\nand has been blocked\r\n",
            ],
            'Status code repeated in the text' => [
                "552 Mailbox quota of 552 MB exceeded\r\n",
                '',
                "Mailbox quota of 552 MB exceeded\r\n",
            ],
        ];
    }
}
