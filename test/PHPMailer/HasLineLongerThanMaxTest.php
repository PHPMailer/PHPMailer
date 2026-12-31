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
 * Test line length detection and handling.
 */
final class HasLineLongerThanMaxTest extends PreSendTestCase
{
    /**
     * @dataProvider lineAtTheLimitCases
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     * @param string $line
     */
    public function testLineAtTheLimit($line)
    {
        self::assertFalse(PHPMailer::hasLineLongerThanMax($line));
    }

    /**
     * @return array
     */
    public static function lineAtTheLimitCases()
    {
        $line = str_repeat('0', PHPMailer::MAX_LINE_LENGTH);

        return [
            'line without trailing break' => [$line],
            'line with trailing break' => [$line . PHPMailer::getLE()],
            'line after earlier break' => ['text' . PHPMailer::getLE() . $line],
            'line after a bare LF' => ["text\n" . $line],
            'line after a bare CR' => ["text\r" . $line],
            'line between bare CRs' => ["text\r" . $line . "\rtext"],
        ];
    }

    /**
     * @dataProvider lineOverTheLimitCases
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     * @param string $line
     */
    public function testLineOverTheLimitWithoutATrailingBreak($line)
    {
        self::assertTrue(PHPMailer::hasLineLongerThanMax($line));
    }

    /**
     * @return array
     */
    public static function lineOverTheLimitCases()
    {
        $line = str_repeat('1', PHPMailer::MAX_LINE_LENGTH + 1);

        return [
            'line without trailing break' => [$line],
            'line with trailing break' => [$line . PHPMailer::getLE()],
            'line after earlier break' => ['text' . PHPMailer::getLE() . $line],
            'line after a bare LF' => ["text\n" . $line],
            'line after a bare CR' => ["text\r" . $line],
            'line between bare CRs' => ["text\r" . $line . "\rtext"],
        ];
    }

    /**
     * Test that a body whose only long line is the last one, with no line break after it,
     * still gets a transfer encoding that keeps every sent line within the limit.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testLongLastLineWithoutTrailingBreakSwitchesEncoding()
    {
        $this->Mail->Encoding = '8bit';
        $this->Mail->Body = str_repeat('1', PHPMailer::MAX_LINE_LENGTH + 1);
        $this->Mail->preSend();
        $message = $this->Mail->getSentMIMEMessage();

        self::assertStringContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $message,
            'Long last line did not cause transfer encoding switch.'
        );
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($message),
            'Long line not corrected (Max: ' . PHPMailer::MAX_LINE_LENGTH . ' chars)'
        );
    }

    /**
     * Test that a long line after a bare CR, which is normalized to a line break when sending,
     * causes a transfer encoding switch in both the body and the plain-text alternative.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testLongLineAfterBareCRSwitchesEncoding()
    {
        $line = str_repeat('1', PHPMailer::MAX_LINE_LENGTH + 1);
        $this->Mail->isHTML();
        $this->Mail->Body = "<p>html</p>\r" . $line;
        $this->Mail->AltBody = "text\r" . $line;
        $this->Mail->Encoding = '8bit';
        $this->Mail->preSend();
        $message = $this->Mail->getSentMIMEMessage();

        self::assertSame(
            2,
            substr_count($message, 'Content-Transfer-Encoding: quoted-printable'),
            'Long line after a bare CR did not cause transfer encoding switch.'
        );
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($message),
            'Long line not corrected (Max: ' . PHPMailer::MAX_LINE_LENGTH . ' chars)'
        );
    }

    /**
     * Test that a long last line in the plain-text alternative, with no line break after it,
     * is detected too, and that the alternative part is re-encoded.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testLongLastLineInAltBodySwitchesEncoding()
    {
        $this->Mail->isHTML();
        $this->Mail->Body = '<p>html</p>';
        $this->Mail->AltBody = str_repeat('1', PHPMailer::MAX_LINE_LENGTH + 1);
        $this->Mail->Encoding = '8bit';
        $this->Mail->preSend();
        $message = $this->Mail->getSentMIMEMessage();

        self::assertStringContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $message,
            'Long last line in the alternative body did not cause transfer encoding switch.'
        );
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($message),
            'Long line in the alternative body not corrected (Max: ' . PHPMailer::MAX_LINE_LENGTH . ' chars)'
        );
    }

    /**
     * Test constructing a multipart message that contains lines that are too long for RFC compliance.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testLongBody()
    {
        $oklen = str_repeat(str_repeat('0', PHPMailer::MAX_LINE_LENGTH) . PHPMailer::getLE(), 2);
        // Use +2 to ensure line length is over limit - LE may only be 1 char.
        $badlen = str_repeat(str_repeat('1', PHPMailer::MAX_LINE_LENGTH + 2) . PHPMailer::getLE(), 2);

        $this->Mail->Body = 'This message contains lines that are too long.' .
            PHPMailer::getLE() . $oklen . $badlen . $oklen;
        self::assertTrue(
            PHPMailer::hasLineLongerThanMax($this->Mail->Body),
            'Test content does not contain long lines!'
        );

        $this->Mail->isHTML();
        $this->buildBody();
        $this->Mail->AltBody = $this->Mail->Body;
        $this->Mail->Encoding = '8bit';
        $this->Mail->preSend();
        $message = $this->Mail->getSentMIMEMessage();
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($message),
            'Long line not corrected (Max: ' . (PHPMailer::MAX_LINE_LENGTH + strlen(PHPMailer::getLE())) . ' chars)'
        );
        self::assertStringContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $message,
            'Long line did not cause transfer encoding switch.'
        );
    }

    /**
     * Test constructing a SMIME signed message that contains lines that are too long for RFC compliance.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testLongBodySmime()
    {
        $oklen = str_repeat(str_repeat('0', PHPMailer::MAX_LINE_LENGTH) . PHPMailer::getLE(), 2);
        // Use +2 to ensure line length is over limit - LE may only be 1 char.
        $badlen = str_repeat(str_repeat('1', PHPMailer::MAX_LINE_LENGTH + 2) . PHPMailer::getLE(), 2);

        $this->Mail->Body = 'This message contains lines that are too long.' .
            PHPMailer::getLE() . $oklen . $badlen . $oklen;
        self::assertTrue(
            PHPMailer::hasLineLongerThanMax($this->Mail->Body),
            'Test content does not contain long lines!'
        );

        $this->Mail->isHTML();
        $this->buildBody();
        #$this->Mail->AltBody = $this->Mail->Body;
        $this->Mail->Encoding = '8bit';
        $this->Mail->sign(
            __DIR__ . '/../Fixtures/HasLineLongerThanMaxTest/cert.pem',
            __DIR__ . '/../Fixtures/HasLineLongerThanMaxTest/key.pem',
            null
        );
        $this->Mail->preSend();
        $message = $this->Mail->getSentMIMEMessage();
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($message),
            'Long line not corrected (Max: ' . (PHPMailer::MAX_LINE_LENGTH + strlen(PHPMailer::getLE())) . ' chars)'
        );
        self::assertStringContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $message,
            'Long line did not cause transfer encoding switch.'
        );
    }

    /**
     * Test constructing a message that does NOT contain lines that are too long for RFC compliance.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testShortBody()
    {
        $oklen = str_repeat(str_repeat('0', PHPMailer::MAX_LINE_LENGTH) . PHPMailer::getLE(), 10);

        $this->Mail->Body = 'This message does not contain lines that are too long.' .
            PHPMailer::getLE() . $oklen;
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($this->Mail->Body),
            'Test content contains long lines!'
        );

        $this->buildBody();
        $this->Mail->Encoding = '8bit';
        $this->Mail->preSend();
        $message = $this->Mail->getSentMIMEMessage();
        self::assertFalse(PHPMailer::hasLineLongerThanMax($message), 'Long line not corrected.');
        self::assertStringNotContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $message,
            'Short line caused transfer encoding switch.'
        );
    }

    /**
     * Test line length detection.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
     * @covers \PHPMailer\PHPMailer\PHPMailer::hasLineLongerThanMax
     */
    public function testLineLength()
    {
        // May have been altered by earlier tests, can interfere with line break format.
        $this->Mail->isSMTP();
        $this->Mail->preSend();
        $oklen = str_repeat(str_repeat('0', PHPMailer::MAX_LINE_LENGTH) . "\r\n", 2);
        $badlen = str_repeat(str_repeat('1', PHPMailer::MAX_LINE_LENGTH + 1) . "\r\n", 2);
        self::assertTrue(PHPMailer::hasLineLongerThanMax($badlen), 'Long line not detected (only)');
        self::assertTrue(PHPMailer::hasLineLongerThanMax($oklen . $badlen), 'Long line not detected (first)');
        self::assertTrue(PHPMailer::hasLineLongerThanMax($badlen . $oklen), 'Long line not detected (last)');
        self::assertTrue(
            PHPMailer::hasLineLongerThanMax($oklen . $badlen . $oklen),
            'Long line not detected (middle)'
        );
        self::assertFalse(PHPMailer::hasLineLongerThanMax($oklen), 'Long line false positive');

        $this->Mail->isHTML(false);
        $this->Mail->Subject .= ': Line length test';
        $this->Mail->CharSet = 'UTF-8';
        $this->Mail->Encoding = '8bit';
        $this->Mail->Body = $oklen . $badlen . $oklen . $badlen;
        $this->buildBody();
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringContainsString(
            'Content-Transfer-Encoding: quoted-printable',
            $this->Mail->getSentMIMEMessage(),
            'Long line did not override transfer encoding'
        );
    }
}
