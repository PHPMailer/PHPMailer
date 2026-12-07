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
 * Test the DSN RET and ENVID parameters of the MAIL command (RFC 3461).
 *
 * @covers \PHPMailer\PHPMailer\SMTP::mail
 */
final class SMTPMailDsnTest extends TestCase
{
    /**
     * @dataProvider dataMailCommand
     *
     * @param bool   $dsn      Whether the server advertises DSN.
     * @param string $ret      RET value.
     * @param string $envid    ENVID value.
     * @param string $expected Expected MAIL command.
     */
    public function testMailCommand($dsn, $ret, $envid, $expected)
    {
        $smtp = new SMTPMailDsnRecorder($dsn);
        $smtp->mail('sender@example.com', $ret, $envid);
        self::assertSame($expected, $smtp->sent);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataMailCommand()
    {
        $from = 'MAIL FROM:<sender@example.com>';

        return [
            'no DSN parameters' => [true, '', '', $from],
            'RET and ENVID' => [true, 'hdrs', 'abc123', $from . ' RET=HDRS ENVID=abc123'],
            'server without DSN' => [false, 'FULL', 'abc123', $from],
            'invalid RET ignored' => [true, 'FULL SIZE=1', '', $from],
            'ENVID is xtext-encoded' => [true, '', 'a=b c+d', $from . ' ENVID=a+3Db+20c+2Bd'],
            'ENVID of 100 characters' => [true, '', str_repeat('x', 100), $from . ' ENVID=' . str_repeat('x', 100)],
            'ENVID too long ignored' => [true, 'FULL', str_repeat('x', 101), $from . ' RET=FULL'],
            'ENVID too long once encoded ignored' => [true, 'FULL', str_repeat('=', 34), $from . ' RET=FULL'],
            'ENVID with line break ignored' => [true, 'FULL', "abc\r\nRCPT TO:<x@example.com>", $from . ' RET=FULL'],
            'ENVID with 8-bit character ignored' => [true, '', "caf\xC3\xA9", $from],
        ];
    }
}

/**
 * Records the MAIL command instead of sending it.
 */
class SMTPMailDsnRecorder extends SMTP
{
    public $sent = '';

    public function __construct($dsn)
    {
        $this->server_caps = $dsn ? ['DSN' => true] : ['EHLO' => true];
    }

    protected function sendCommand($command, $commandstring, $expect)
    {
        $this->sent = $commandstring;

        return true;
    }
}
