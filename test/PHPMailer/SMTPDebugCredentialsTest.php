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
 * Test that credentials are kept out of the debug output below the lowest level.
 *
 * @covers \PHPMailer\PHPMailer\SMTP::client_send
 */
final class SMTPDebugCredentialsTest extends TestCase
{
    /**
     * Send data as a command and return what the debug output shows for it.
     *
     * @param string $data
     * @param string $command
     * @param int    $level
     *
     * @return string
     */
    private function debugOutputFor($data, $command, $level)
    {
        if (stripos(PHP_OS, 'WIN') === 0) {
            self::markTestSkipped('Needs UNIX socket pairs');
        }
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $smtp = new SMTP();
        $property = new \ReflectionProperty($smtp, 'smtp_conn');
        if (\PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $property->setValue($smtp, $pair[0]);
        $output = '';
        $smtp->do_debug = $level;
        $smtp->Debugoutput = static function ($str) use (&$output) {
            $output .= $str;
        };

        $smtp->client_send($data . SMTP::LE, $command);
        self::assertSame($data . SMTP::LE, fgets($pair[1]), 'The command itself must be sent unchanged');
        fclose($pair[0]);
        fclose($pair[1]);

        return $output;
    }

    /**
     * @dataProvider dataCredentialCommands
     *
     * @param string $data
     * @param string $command
     */
    public function testCredentialsAreHidden($data, $command)
    {
        $output = $this->debugOutputFor($data, $command, SMTP::DEBUG_SERVER);
        self::assertStringNotContainsString('c2VjcmV0', $output);
        self::assertStringContainsString('[credentials hidden]', $output);
    }

    /**
     * @dataProvider dataCredentialCommands
     *
     * @param string $data
     * @param string $command
     */
    public function testCredentialsAreShownAtLowLevel($data, $command)
    {
        $output = $this->debugOutputFor($data, $command, SMTP::DEBUG_LOWLEVEL);
        self::assertStringContainsString('c2VjcmV0', $output);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataCredentialCommands()
    {
        return [
            'password' => ['c2VjcmV0', 'Password'],
            'XOAUTH2 token on the AUTH line' => ['AUTH XOAUTH2 c2VjcmV0', 'AUTH'],
            'XOAUTH2 token on its own line' => ['c2VjcmV0', 'OAuth TOKEN'],
        ];
    }

    /**
     * Other AUTH lines carry no credentials and stay visible.
     */
    public function testAuthCommandWithoutTokenIsShown()
    {
        self::assertStringContainsString(
            'AUTH LOGIN',
            $this->debugOutputFor('AUTH LOGIN', 'AUTH', SMTP::DEBUG_SERVER)
        );
        self::assertStringContainsString(
            'AUTH XOAUTH2',
            $this->debugOutputFor('AUTH XOAUTH2', 'AUTH', SMTP::DEBUG_SERVER)
        );
    }
}
