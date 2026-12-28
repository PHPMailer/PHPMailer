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

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\Test\PreSendTestCase;

/**
 * Test header encoding, in particular phrase (display name) quoting in SMTPUTF8 mode.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::encodeHeader
 */
final class EncodeHeaderTest extends PreSendTestCase
{
    /**
     * Test that a display name is quoted and escaped correctly, in both SMTPUTF8 and non-SMTPUTF8 mode.
     *
     * @dataProvider dataEncodeHeaderPhrase
     *
     * @param string      $input         Input display name.
     * @param string      $expectedAscii Expected header value with UseSMTPUTF8 = false.
     * @param string|null $expectedUtf8  Expected header value with UseSMTPUTF8 = true,
     *                                   or null if the same as $expectedAscii.
     */
    public function testEncodeHeaderPhrase($input, $expectedAscii, $expectedUtf8 = null)
    {
        if ($expectedUtf8 === null) {
            $expectedUtf8 = $expectedAscii;
        }

        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;

        $this->Mail->UseSMTPUTF8 = false;
        self::assertSame(
            $expectedAscii,
            $this->Mail->encodeHeader($input, 'phrase'),
            'Phrase encoding mismatch with UseSMTPUTF8 = false'
        );

        $this->Mail->UseSMTPUTF8 = true;
        self::assertSame(
            $expectedUtf8,
            $this->Mail->encodeHeader($input, 'phrase'),
            'Phrase encoding mismatch with UseSMTPUTF8 = true'
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataEncodeHeaderPhrase()
    {
        return [
            'Atom-safe name is not quoted' => [
                'input'         => 'Plain Name',
                'expectedAscii' => 'Plain Name',
            ],
            'Empty name' => [
                'input'         => '',
                'expectedAscii' => '',
            ],
            'Single atom char' => [
                'input'         => 'a',
                'expectedAscii' => 'a',
            ],
            'All atom chars unquoted' => [
                'input'         => "Z9!#\$%&'*+/=?^_`{|}~ ABCxyz0189",
                'expectedAscii' => "Z9!#\$%&'*+/=?^_`{|}~ ABCxyz0189",
            ],
            'Leading and trailing spaces are preserved, no quoting needed (space is an atom char)' => [
                'input'         => '  Padded Name  ',
                'expectedAscii' => '  Padded Name  ',
            ],
            'Name with specials is quoted: address-list injection payload' => [
                'input'         => 'Alice <evil@attacker.test>, Bob',
                'expectedAscii' => '"Alice <evil@attacker.test>, Bob"',
            ],
            'Unbalanced quote payload stays inert' => [
                'input'         => 'Alice "evil@attacker.test>, Bob',
                'expectedAscii' => '"Alice \"evil@attacker.test>, Bob"',
            ],
            'Name with double quote is escaped' => [
                'input'         => 'He said "hi"',
                'expectedAscii' => '"He said \"hi\""',
            ],
            'Name with trailing backslash is escaped' => [
                'input'         => 'Bob \\',
                'expectedAscii' => '"Bob \\\\"',
            ],
            'Name with embedded backslash is escaped' => [
                'input'         => 'a\\b',
                'expectedAscii' => '"a\\\\b"',
            ],
            'Backslash before quote cannot escape the closing quote' => [
                'input'         => 'Alice \" <x@y>, Bob',
                'expectedAscii' => '"Alice \\\\\\" <x@y>, Bob"',
            ],
            'Name with control chars is quoted with escapes' => [
                'input'         => "a\tb",
                'expectedAscii' => "\"a\tb\"",
            ],
            'Name with CRLF cannot break out of the quoted string' => [
                'input'         => "Alice\r\nBob <x@y.test>",
                'expectedAscii' => '"AliceBob <x@y.test>"',
            ],
            'Unicode name is Q-encoded without SMTPUTF8, raw and quoted with it (RFC 6532)' => [
                'input'         => "\xC3\x9Cnal \xC3\x87elik",
                'expectedAscii' => '=?utf-8?Q?=C3=9Cnal_=C3=87elik?=',
                'expectedUtf8'  => "\"\xC3\x9Cnal \xC3\x87elik\"",
            ],
            'Unicode name with injection payload is quoted with the payload inert' => [
                'input'         => "\xC3\x9Cnal <evil@x.test>, \xC3\x87elik",
                'expectedAscii' => '=?utf-8?Q?=C3=9Cnal_=3Cevil=40x=2Etest=3E=2C_=C3=87elik?=',
                'expectedUtf8'  => "\"\xC3\x9Cnal <evil@x.test>, \xC3\x87elik\"",
            ],
            'Unicode name with double quote is escaped' => [
                'input'         => "He said \"h\xC3\xAD\"",
                'expectedAscii' => '=?utf-8?Q?He_said_=22h=C3=AD=22?=',
                'expectedUtf8'  => "\"He said \\\"h\xC3\xAD\\\"\"",
            ],
            'Unicode name with backslash is escaped' => [
                'input'         => "Bob\\ \xC3\x9Cnal",
                'expectedAscii' => '=?utf-8?Q?Bob=5C_=C3=9Cnal?=',
                'expectedUtf8'  => "\"Bob\\\\ \xC3\x9Cnal\"",
            ],
        ];
    }

    /**
     * Test the charset label used for 7-bit header values.
     *
     * @dataProvider dataEncodeHeaderCharset
     *
     * @param string $input    The header value to encode.
     * @param string $expected The expected function return value.
     * @param string $charset  The charset to use.
     */
    public function testEncodeHeaderCharset($input, $expected, $charset)
    {
        $this->Mail->CharSet = $charset;

        self::assertSame($expected, $this->Mail->encodeHeader($input));
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataEncodeHeaderCharset()
    {
        return [
            'ISO-2022-JP text keeps its charset label even though it is 7-bit' => [
                //"Test" in Japanese katakana, converted to ISO-2022-JP
                'input'    => "\x1B\$B%F%9%H\x1B(B",
                'expected' => '=?ISO-2022-JP?Q?=1B$B%F%9%H=1B(B?=',
                'charset'  => 'ISO-2022-JP',
            ],
            'ISO-2022-JP text in the middle of ASCII text keeps its charset label' => [
                'input'    => "Re: \x1B\$B%F%9%H\x1B(B",
                'expected' => '=?ISO-2022-JP?Q?Re:_=1B$B%F%9%H=1B(B?=',
                'charset'  => 'ISO-2022-JP',
            ],
            'Plain ASCII text with an ISO-2022-JP charset is not encoded' => [
                'input'    => 'Test',
                'expected' => 'Test',
                'charset'  => 'ISO-2022-JP',
            ],
            'ASCII text with a control character keeps an ISO-2022-JP charset label' => [
                'input'    => "Joe\x7FBloggs",
                'expected' => '=?ISO-2022-JP?Q?Joe=7FBloggs?=',
                'charset'  => 'ISO-2022-JP',
            ],
            'ASCII text with a control character still falls back to us-ascii' => [
                'input'    => "Joe\x7FBloggs",
                'expected' => '=?us-ascii?Q?Joe=7FBloggs?=',
                'charset'  => 'utf-8',
            ],
            'Text in a charset that mbstring does not know is B-encoded' => [
                //"Hello" in Hebrew, windows-1255
                'input'    => "\xF9\xEC\xE5\xED",
                'expected' => '=?windows-1255?B?+ezl7Q==?=',
                'charset'  => 'windows-1255',
            ],
        ];
    }

    /**
     * Test that the text position still returns raw unencoded UTF-8 under SMTPUTF8
     * (e.g. for subjects), and is Q-encoded otherwise.
     */
    public function testEncodeHeaderTextSMTPUTF8PassThrough()
    {
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;

        $this->Mail->UseSMTPUTF8 = true;
        self::assertSame(
            "\xC3\x9Cnal \xC3\x87elik",
            $this->Mail->encodeHeader("\xC3\x9Cnal \xC3\x87elik")
        );

        $this->Mail->UseSMTPUTF8 = false;
        self::assertSame(
            '=?utf-8?Q?=C3=9Cnal_=C3=87elik?=',
            $this->Mail->encodeHeader("\xC3\x9Cnal \xC3\x87elik")
        );
    }

    /**
     * Test the exact scenario from the security report: an attacker-controlled display
     * name containing an address-list payload, combined with a recipient address which
     * has a Unicode local part, causing SMTPUTF8 mode to be enabled during preSend().
     *
     * The To header must contain exactly one mailbox, with the payload inert.
     */
    public function testSMTPUTF8AddressListInjection()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }

        PHPMailer::$validator = 'php';

        $this->Mail->isSendmail();
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->Subject .= ': SMTPUTF8 address-list injection';
        $this->Mail->clearAllRecipients();
        $this->Mail->setFrom('noreply@example.com', 'Site');
        //Both the address and the name are attacker-controlled via a signup/contact form.
        self::assertTrue(
            $this->Mail->addAddress("\xC3\xBCser@attacker.test", 'Alice <evil@attacker.test>, Bob')
        );

        $this->buildBody();
        $this->Mail->preSend();

        self::assertTrue($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 mode was not enabled');

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString(
            "To: \"Alice <evil@attacker.test>, Bob\" <\xC3\xBCser@attacker.test>",
            $message,
            'The display name was not neutralised, allowing address-list injection'
        );
        //The payload must not be able to create a second mailbox.
        self::assertStringNotContainsString(
            'To: Alice <evil@attacker.test>',
            $message,
            'The injected address became a real mailbox in the To header'
        );
    }
}
