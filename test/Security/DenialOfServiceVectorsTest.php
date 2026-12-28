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

namespace PHPMailer\Test\Security;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\Test\SendTestCase;

/**
 * Test denial of service attack vectors, which have been mitigated.
 *
 * @coversNothing
 */
final class DenialOfServiceVectorsTest extends SendTestCase
{
    /**
     * Test this denial of service attack.
     */
    public function testDenialOfServiceAttack1()
    {
        $this->Mail->Body = 'This should no longer cause a denial of service.';
        $this->buildBody();

        $this->Mail->Subject = substr(str_repeat('0123456789', 100), 0, 998);
        self::assertTrue($this->Mail->send(), $this->Mail->ErrorInfo);
    }

    /**
     * Tests this denial of service attack.
     *
     * According to the ticket, this should get stuck in a loop, though I can't make it happen.
     * @link https://sourceforge.net/p/phpmailer/bugs/383/
     *
     * @doesNotPerformAssertions
     */
    public function testDenialOfServiceAttack2()
    {
        // Encoding name longer than 68 chars.
        $this->Mail->Encoding = '1234567890123456789012345678901234567890123456789012345678901234567890';
        // Call wrapText with a zero length value.
        $this->Mail->wrapText(str_repeat('This should no longer cause a denial of service. ', 30), 0);
    }

    /**
     * Test that ISO-2022 shift and escape sequences in headers can't cause an infinite loop
     * in base64EncodeWrapMB(), which previously hung when mb_strlen() counted far fewer
     * characters than the byte length, making the chunk length estimate zero (GHSA-p23h-7qxh-jj2j).
     *
     * @dataProvider dataIso2022HeaderDoS
     *
     * @param string $charSet The charset to send in.
     * @param string $payload The hostile header value.
     */
    public function testIso2022ShiftEscapeSequencesInHeaders($charSet, $payload)
    {
        $this->Mail->CharSet = $charSet;
        $this->Mail->Body = 'This should no longer cause a denial of service.';
        $this->buildBody();

        //Subject (text position).
        $this->Mail->Subject = $payload;
        //Custom header (text position).
        $this->Mail->addCustomHeader('X-DoS', $payload);
        //Display name (phrase position).
        $this->Mail->addAddress('somebody@example.com', $payload);
        //Attachment filename (phrase position via encodeHeader).
        $this->Mail->addStringAttachment('content', $payload);

        self::assertTrue($this->Mail->send(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();

        //The hostile headers must have been RFC 2047 encoded (Q or B), not passed
        //through raw, proving the encoding path completed and produced valid output.
        self::assertMatchesRegularExpression(
            '/=\?' . $charSet . '\?[QB]\?[^?\r\n]*\?=/',
            $message,
            'Expected an encoded word in the sent message'
        );
        //No line may exceed the maximum line length.
        self::assertFalse(
            PHPMailer::hasLineLongerThanMax($message),
            'No message line may exceed the maximum line length'
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataIso2022HeaderDoS()
    {
        //Shift-in bytes followed by one character: mb_strlen() counts 1 for 42 bytes.
        $si_payload = str_repeat("\x0e", 41) . 'A';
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
}
