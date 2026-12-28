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
 * Test that line breaks in property values can't add lines to the message headers.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::base64EncodeWrapMB
 * @covers \PHPMailer\PHPMailer\PHPMailer::createHeader
 * @covers \PHPMailer\PHPMailer\PHPMailer::encodeHeader
 * @covers \PHPMailer\PHPMailer\PHPMailer::getBoundary
 * @covers \PHPMailer\PHPMailer\PHPMailer::validateAddress
 */
final class HeaderLineBreaksTest extends PreSendTestCase
{
    /**
     * A value that would add a header of its own if its line break were kept.
     *
     * @var string
     */
    const INJECTION = "\r\nX-Injected: yes";

    /**
     * Build the message and check that no line of it starts with the injected header.
     */
    private function assertNothingInjected()
    {
        $this->Mail->Body = "Caf\xc3\xa9";
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertDoesNotMatchRegularExpression('/^X-Injected:/m', $this->Mail->getSentMIMEMessage());
    }

    /**
     * Test that base64EncodeWrapMB() terminates and produces valid, decodable output
     * for ISO-2022 payloads made of shift and escape sequences, where mb_strlen()
     * counts far fewer characters than there are bytes, which previously made the
     * chunk length estimate zero and the loop run forever (GHSA-p23h-7qxh-jj2j).
     *
     * @dataProvider dataBase64EncodeWrapMBProgress
     *
     * @param string $charSet The charset to encode in.
     * @param string $payload The header value to encode.
     */
    public function testBase64EncodeWrapMBMakesProgress($charSet, $payload)
    {
        $this->Mail->CharSet = $charSet;

        $encoded = $this->Mail->base64EncodeWrapMB($payload, "\n");

        self::assertNotSame('', $encoded, 'Encoded output must not be empty');
        //Every line must be decodable base64 and fit in an encoded word.
        $length = 75 - strlen('=?' . $charSet . '?B?') - 3;
        foreach (explode("\n", $encoded) as $line) {
            self::assertLessThanOrEqual(
                $length,
                strlen($line),
                'Encoded line exceeds the space available in an encoded word'
            );
        }
        //The output must be decodable base64; mb_substr() may normalise redundant
        //ISO-2022 escape sequences, so the result is not required to round-trip.
        self::assertNotFalse(base64_decode($encoded), 'Encoded output must be valid base64');
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataBase64EncodeWrapMBProgress()
    {
        //Shift-in bytes followed by one character: mb_strlen() counts 1 for 42 bytes.
        $si_payload = str_repeat("\x0e", 41) . 'A';
        //Shift-in bytes only: mb_strlen() counts 0 characters, which must not make
        //the encoder drop the content entirely.
        $si_only_payload = str_repeat("\x0e", 41);
        //Alternating ISO-2022 escape sequences and shift-in bytes drive the
        //estimated average chunk length to zero: mb_strlen() counts 1 for 81 bytes.
        $esc_si_payload = str_repeat("\x1b\$B\x0e", 20) . 'A';
        //Redundant escape sequences: mb_strlen() counts 50 for 400 bytes.
        $esc_payload = str_repeat("\x1b\$B", 100) . str_repeat('A', 100);

        return [
            'ISO-2022-JP: shift-in run' => [
                'charSet' => 'ISO-2022-JP',
                'payload' => $si_payload,
            ],
            'ISO-2022-JP: shift-in only, mb_strlen() counts zero characters' => [
                'charSet' => 'ISO-2022-JP',
                'payload' => $si_only_payload,
            ],
            'ISO-2022-JP: escape and shift-in run makes no progress' => [
                'charSet' => 'ISO-2022-JP',
                'payload' => $esc_si_payload,
            ],
            'ISO-2022-JP: redundant escape sequences' => [
                'charSet' => 'ISO-2022-JP',
                'payload' => $esc_payload,
            ],
            'ISO-2022-KR: shift-in run' => [
                'charSet' => 'ISO-2022-KR',
                'payload' => $si_payload,
            ],
            'ISO-2022-KR: shift-in only, mb_strlen() counts zero characters' => [
                'charSet' => 'ISO-2022-KR',
                'payload' => $si_only_payload,
            ],
            'ISO-2022-KR: escape and shift-in run' => [
                'charSet' => 'ISO-2022-KR',
                'payload' => $esc_si_payload,
            ],
            'ISO-2022-KR: redundant escape sequences' => [
                'charSet' => 'ISO-2022-KR',
                'payload' => $esc_payload,
            ],
        ];
    }

    public function testCharSetInEncodedHeader()
    {
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8 . '?Q?x?=' . self::INJECTION . "\r\nX-Rest: =?utf-8";
        $this->Mail->Subject = "A subject with one accent, caf\xc3\xa9, and enough plain text";
        $this->assertNothingInjected();
    }

    public function testCharSetInBodyPart()
    {
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8 . self::INJECTION;
        $this->Mail->AltBody = "Caf\xc3\xa9";
        $this->assertNothingInjected();
    }

    public function testContentTypeInBodyPart()
    {
        $this->Mail->ContentType = PHPMailer::CONTENT_TYPE_PLAINTEXT . self::INJECTION;
        $this->Mail->addStringAttachment('content', 'file.txt');
        $this->assertNothingInjected();
    }

    public function testConfirmReadingTo()
    {
        $this->Mail->ConfirmReadingTo = 'reader@example.com>' . self::INJECTION;
        self::assertDoesNotMatchRegularExpression('/^X-Injected:/m', $this->Mail->createHeader());
    }

    /**
     * An address with a line break is refused before a custom validator gets to see it.
     */
    public function testCustomValidatorDoesNotGetLineBreaks()
    {
        $acceptAnything = static function () {
            return true;
        };
        self::assertTrue(PHPMailer::validateAddress('user@example.com', $acceptAnything));
        self::assertFalse(PHPMailer::validateAddress('user@example.com' . self::INJECTION, $acceptAnything));
        self::assertFalse(PHPMailer::validateAddress("user@example.com\n", $acceptAnything));
    }
}
