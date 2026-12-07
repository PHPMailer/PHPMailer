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
 * Test that the DSN NOTIFY parameter is only sent when it is allowed and has a value.
 *
 * @covers \PHPMailer\PHPMailer\SMTP::recipient
 */
final class SMTPRecipientNotifyTest extends TestCase
{
    /**
     * Send RCPT TO after EHLO and return the RCPT TO line the server received.
     *
     * @param string $ehloReply The server's reply to EHLO.
     * @param string $dsn       The DSN notifications asked for.
     *
     * @return string
     */
    private function rcptLineFor($ehloReply, $dsn)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $smtp = new SMTPScriptedServer();
        $smtp->Timelimit = 2;
        $smtp->replies = $ehloReply . "250 2.1.5 OK\r\n";
        $smtp->connect('mail.example.com');

        self::assertTrue($smtp->hello('client.example.com'));
        self::assertTrue($smtp->recipient('to@example.com', $dsn));
        $sent = explode("\r\n", $smtp->received());

        return $sent[1];
    }

    /**
     * @dataProvider dataNotify
     *
     * @param string $ehloReply The server's reply to EHLO.
     * @param string $dsn       The DSN notifications asked for.
     * @param string $expected  The RCPT TO line that should be sent.
     */
    public function testNotifyParameter($ehloReply, $dsn, $expected)
    {
        self::assertSame($expected, $this->rcptLineFor($ehloReply, $dsn));
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataNotify()
    {
        $withDsn = "250-mail.example.com\r\n250 DSN\r\n";
        $withoutDsn = "250-mail.example.com\r\n250 8BITMIME\r\n";

        return [
            'DSN supported' => [
                $withDsn,
                'SUCCESS,FAILURE',
                'RCPT TO:<to@example.com> NOTIFY=SUCCESS,FAILURE',
            ],
            'NEVER overrides the others' => [
                $withDsn,
                'never,delay',
                'RCPT TO:<to@example.com> NOTIFY=NEVER',
            ],
            'DSN not supported' => [
                $withoutDsn,
                'SUCCESS,FAILURE',
                'RCPT TO:<to@example.com>',
            ],
            'No recognised notification' => [
                $withDsn,
                'ALWAYS',
                'RCPT TO:<to@example.com>',
            ],
            'No notifications asked for' => [
                $withDsn,
                '',
                'RCPT TO:<to@example.com>',
            ],
        ];
    }
}
