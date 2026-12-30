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
 * Test how the Encoding property is handled while building/sending body content.
 */
final class BodyEncodingTest extends PreSendTestCase
{
    /**
     * For plain ASCII content, requested 8bit encoding should be downgraded to 7bit.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
     */
    public function testEncodingDowngradesTo7BitForAsciiBody()
    {
        $this->Mail->Body = 'Only ASCII body content.';
        $this->Mail->Encoding = PHPMailer::ENCODING_8BIT;
        $this->buildBody();

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        //RFC 2045 section 6.1: 7bit is the default, so no header is added
        self::assertStringNotContainsString(
            'Content-Transfer-Encoding:',
            $this->Mail->getSentMIMEMessage(),
            'ASCII body was not sent as 7bit'
        );
        self::assertSame(PHPMailer::ENCODING_8BIT, $this->Mail->Encoding, 'Encoding property was changed');
    }

    /**
     * The 7bit downgrade labels the body parts of a multipart message as us-ascii,
     * except in a 7-bit charset such as ISO-2022-JP, which can't be read without its own label.
     *
     * @dataProvider dataMultipartBodyCharset
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
     *
     * @param string $charset  The message charset.
     * @param string $text     The text to send, in that charset.
     * @param string $expected The expected charset label of the body parts.
     */
    public function testMultipartBodyCharsetLabel($charset, $text, $expected)
    {
        $this->Mail->CharSet = $charset;
        $this->Mail->isHTML();
        $this->Mail->Body = '<p>' . $text . '</p>';
        $this->Mail->AltBody = $text;

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString(
            'Content-Type: text/plain; charset=' . $expected . "\r\n\r\n" . $text . "\r\n",
            $message,
            'Wrong label on the plain-text part'
        );
        self::assertStringContainsString(
            'Content-Type: text/html; charset=' . $expected . "\r\n\r\n<p>" . $text . "</p>\r\n",
            $message,
            'Wrong label on the HTML part'
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataMultipartBodyCharset()
    {
        return [
            'ISO-2022-JP text keeps its charset label' => [
                'charset'  => 'ISO-2022-JP',
                //"Test" in Japanese katakana, converted to ISO-2022-JP
                'text'     => "\x1B\$B%F%9%H\x1B(B",
                'expected' => 'ISO-2022-JP',
            ],
            'ASCII text in UTF-8 falls back to us-ascii' => [
                'charset'  => PHPMailer::CHARSET_UTF8,
                'text'     => 'Test',
                'expected' => PHPMailer::CHARSET_ASCII,
            ],
        ];
    }

    /**
     * For body content containing 8-bit characters, 8bit encoding should be retained.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
     */
    public function testEncodingRetains8BitForNonAsciiBody()
    {
        $this->Mail->Body = 'Body with 8-bit char: café';
        $this->Mail->Encoding = PHPMailer::ENCODING_8BIT;
        $this->buildBody();

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertSame(PHPMailer::ENCODING_8BIT, $this->Mail->Encoding);
        self::assertStringContainsString(
            'Content-Transfer-Encoding: 8bit',
            $this->Mail->getSentMIMEMessage(),
            'Expected 8bit transfer encoding header not found'
        );
    }

    /**
     * Lines longer than RFC limits should force quoted-printable body encoding.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testLongLinesForceQuotedPrintableEncoding()
    {
        $this->Mail->Body = str_repeat('A', PHPMailer::MAX_LINE_LENGTH + 5);
        $this->Mail->Encoding = PHPMailer::ENCODING_8BIT;
        $this->buildBody();

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $this->Mail->getSentMIMEMessage(),
            'Long line did not cause quoted-printable override'
        );
        self::assertSame(PHPMailer::ENCODING_8BIT, $this->Mail->Encoding, 'Encoding property was changed');
    }

    /**
     * Quoted-printable text parts must keep their line breaks as line breaks (RFC 2045 section 6.7 rule 4),
     * whichever line breaks were used in the body.
     *
     * @dataProvider dataQuotedPrintableLineBreaks
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
     * @covers \PHPMailer\PHPMailer\PHPMailer::encodeText
     *
     * @param string $encoding The requested encoding.
     * @param string $break    The line break used in the body.
     * @param string $line     The last line of the body.
     */
    public function testQuotedPrintableKeepsLineBreaks($encoding, $break, $line)
    {
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->Encoding = $encoding;
        $this->Mail->isHTML();
        $this->Mail->Body = '<p>One</p>' . $break . '<p>Two</p>' . $break . $line;
        $this->Mail->AltBody = 'One' . $break . 'Two' . $break . $line;

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertSame(2, substr_count($message, 'Content-Transfer-Encoding: quoted-printable'));
        self::assertStringContainsString("\r\n\r\nOne\r\nTwo\r\n", $message, 'Line breaks lost in the plain-text part');
        self::assertStringContainsString(
            "\r\n\r\n<p>One</p>\r\n<p>Two</p>\r\n",
            $message,
            'Line breaks lost in the HTML part'
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataQuotedPrintableLineBreaks()
    {
        $long = str_repeat('A', PHPMailer::MAX_LINE_LENGTH + 5);

        return [
            'LF, encoding set by the user' => [PHPMailer::ENCODING_QUOTED_PRINTABLE, "\n", 'Three'],
            'CR, encoding set by the user' => [PHPMailer::ENCODING_QUOTED_PRINTABLE, "\r", 'Three'],
            'CRLF, encoding set by the user' => [PHPMailer::ENCODING_QUOTED_PRINTABLE, "\r\n", 'Three'],
            'LF, encoding changed for a long line' => [PHPMailer::ENCODING_8BIT, "\n", $long],
        ];
    }

    /**
     * The encoding chosen for one message must not carry over to the next message sent with the same instance.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
     */
    public function testEncodingIsChosenAgainForEachMessage()
    {
        $this->Mail->Encoding = PHPMailer::ENCODING_8BIT;
        $this->Mail->Body = 'Only ASCII body content.';
        $this->buildBody();
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $this->Mail->Body = 'Body with 8-bit char: café';
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringContainsString(
            'Content-Transfer-Encoding: 8bit',
            $this->Mail->getSentMIMEMessage(),
            '8-bit body sent without an 8bit transfer encoding after an ASCII message'
        );

        $this->Mail->Body = str_repeat('A', PHPMailer::MAX_LINE_LENGTH + 5);
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $this->Mail->Body = 'Body with 8-bit char: café';
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringContainsString(
            'Content-Transfer-Encoding: 8bit',
            $this->Mail->getSentMIMEMessage(),
            'Short body still quoted-printable after a message with a long line'
        );
    }

    /**
     * An encoding set explicitly is kept for the next message sent with the same instance.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
     */
    public function testExplicitEncodingIsKeptForNextMessage()
    {
        $this->Mail->Encoding = PHPMailer::ENCODING_BASE64;
        $this->Mail->Body = 'Only ASCII body content.';
        $this->buildBody();

        for ($i = 1; $i <= 2; ++$i) {
            self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
            self::assertStringContainsString(
                'Content-Transfer-Encoding: base64',
                $this->Mail->getSentMIMEMessage(),
                'Message ' . $i . ' was not sent as base64'
            );
            self::assertSame(PHPMailer::ENCODING_BASE64, $this->Mail->Encoding);
        }
    }

    /**
     * SMTPUTF8 mode sends the body as 8bit even if base64 was requested,
     * so lines that are too long must still switch it to quoted-printable.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
     */
    public function testLongLinesForceQuotedPrintableWithBase64AndSMTPUTF8()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $validator = PHPMailer::$validator;
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->Encoding = PHPMailer::ENCODING_BASE64;
        $this->Mail->Body = 'Grüße ' . str_repeat('A', PHPMailer::MAX_LINE_LENGTH + 5);
        $this->buildBody();
        //A Unicode local part needs SMTPUTF8
        $added = $this->Mail->addAddress('jörg@example.com');
        $result = $this->Mail->preSend();
        PHPMailer::$validator = $validator;

        self::assertTrue($added);
        self::assertTrue($result, $this->Mail->ErrorInfo);
        self::assertTrue($this->Mail->needsSMTPUTF8());
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $message,
            'Long line did not cause quoted-printable override in SMTPUTF8 mode'
        );
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($message),
            'Message contains a line longer than RFC 5322 allows'
        );
    }

    /**
     * Invalid Encoding property values should fail during preSend.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createHeader
     * @covers \PHPMailer\PHPMailer\PHPMailer::validateEncoding
     */
    public function testInvalidEncodingFailsPreSend()
    {
        $this->Mail->Body = 'Body for invalid encoding test.';
        $this->Mail->Encoding = 'invalidencoding';
        $this->buildBody();

        self::assertFalse($this->Mail->preSend(), 'Invalid encoding unexpectedly accepted');
        self::assertSame('Unknown encoding: invalidencoding', $this->Mail->ErrorInfo);
    }
}
