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

use PHPMailer\Test\TestCase;

/**
 * Test address formatting.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::addrFormat
 */
final class AddrFormatTest extends TestCase
{
    /**
     * Test formatting an address for use in a message header
     *
     * @dataProvider dataAddrFormat
     *
     * @param array  $addr     A 2-element indexed array, element 0 containing an address, element 1 containing a name
     * @param string $expected The expected function output.
     */
    public function testAddrFormat($addr, $expected)
    {
        $actual = $this->Mail->addrFormat($addr);
        self::assertSame(
            $expected,
            $actual,
            'The return value from addrFormat() did not match the expected output.'
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataAddrFormat()
    {
        return [
            // Test cases with valid addresses.
            'Valid address: address with empty string name' => [
                'addr'     => ['joe@example.com', ''],
                'expected' => 'joe@example.com',
            ],
            'Valid address: address with null name' => [
                'addr'     => ['joe@example.com', null],
                'expected' => 'joe@example.com',
            ],
            'Valid address: address with falsy name' => [
                'addr'     => ['joe@example.com', '0'],
                'expected' => '0 <joe@example.com>',
            ],
            'Valid address: address with truthy name' => [
                'addr'     => ['joe@example.com', 'Joe'],
                'expected' => 'Joe <joe@example.com>',
            ],
            'Valid address: name with double quotes and a backslash' => [
                'addr'     => ['joe@example.com', 'Joe "JB" Blo\\ggs'],
                'expected' => '"Joe \\"JB\\" Blo\\\\ggs" <joe@example.com>',
            ],
            'Valid address: name with a tab, which may stay in a quoted-string' => [
                'addr'     => ['joe@example.com', "Joe\tBloggs"],
                'expected' => "\"Joe\tBloggs\" <joe@example.com>",
            ],
            'Valid address: name with a DEL control character, which is removed' => [
                'addr'     => ['joe@example.com', "Joe\x7FBloggs"],
                'expected' => 'JoeBloggs <joe@example.com>',
            ],
            'Valid address: name with NUL, BEL and ESC control characters, which are removed' => [
                'addr'     => ['joe@example.com', "Joe\x00 \x07Blo\x1Bggs"],
                'expected' => 'Joe Bloggs <joe@example.com>',
            ],
            'Valid address: 8-bit name with a control character, which is removed before encoding' => [
                'addr'     => ['joe@example.com', "J\xF6e\x01 Bloggs"],
                'expected' => '=?iso-8859-1?Q?J=F6e_Bloggs?= <joe@example.com>',
            ],
            'Valid address: name with only control characters' => [
                'addr'     => ['joe@example.com', "\x01\x02"],
                'expected' => 'joe@example.com',
            ],
        ];
    }

    /**
     * ESC is kept in names in 7-bit charsets such as ISO-2022-JP, which need it for their escape sequences.
     * The name below is 山田太郎 in ISO-2022-JP.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::addrFormat
     * @covers \PHPMailer\PHPMailer\PHPMailer::encodeHeader
     */
    public function testAddrFormatKeepsIso2022EscapeSequences()
    {
        $this->Mail->CharSet = 'ISO-2022-JP';
        self::assertSame(
            '=?ISO-2022-JP?Q?=1B=24B=3B3EDB=40O=3A=1B=28B?= <joe@example.com>',
            $this->Mail->addrFormat(['joe@example.com', "\x1B\$B;3EDB@O:\x1B(B"])
        );
    }
}
