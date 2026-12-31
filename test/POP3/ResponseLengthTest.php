<?php

/**
 * PHPMailer - PHP email transport unit tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @copyright 2012 - 2020 Marcus Bointon
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test\POP3;

use PHPMailer\Test\POP3ScriptedServer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Test reading server responses of all lengths that RFC 1939 allows.
 *
 * @covers PHPMailer\PHPMailer\POP3::getResponse
 */
final class ResponseLengthTest extends TestCase
{
    protected function set_up()
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Socket pairs are not available on Windows');
        }
    }

    /**
     * @dataProvider dataResponseLengths
     *
     * @param int $length The length of the response, including its line break.
     */
    public function testLoginAfterLongResponse($length)
    {
        $pop = new POP3ScriptedServer();
        $pop->replies = str_pad('+OK ', $length - 2, 'x') . "\r\n+OK Logged in\r\n+OK Bye\r\n";

        self::assertTrue(
            $pop->authorise('mail.example.com', false, 2, 'user', 'test'),
            implode("\n", $pop->getErrors())
        );
        self::assertSame("USER user\r\nPASS test\r\nQUIT\r\n", $pop->received);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public function dataResponseLengths()
    {
        return [
            'Longest response that was read completely' => [127],
            'One byte longer' => [128],
            'Longest response in RFC 1939' => [512],
        ];
    }
}
