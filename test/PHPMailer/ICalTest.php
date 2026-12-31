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
 * Test ICal calendar events handling.
 */
final class ICalTest extends PreSendTestCase
{
    /**
     * @dataProvider dataICalMethod
     * @covers       \PHPMailer\PHPMailer\PHPMailer::createBody
     *
     * @param string $methodLine The Ical method line to use.
     * @param string $expected   The expected method in the content type header.
     */
    public function testICalMethod($methodLine, $expected)
    {
        $this->Mail->Subject .= ': ICal method';
        $this->Mail->Body = '<h3>ICal method test.</h3>';
        $this->Mail->AltBody = 'ICal method test.';
        $this->Mail->Ical = 'BEGIN:VCALENDAR'
            . "\r\nVERSION:2.0"
            . "\r\nPRODID:-//PHPMailer//PHPMailer Calendar Plugin 1.0//EN"
            . $methodLine
            . "\r\nCALSCALE:GREGORIAN"
            . "\r\nX-MICROSOFT-CALSCALE:GREGORIAN"
            . "\r\nBEGIN:VEVENT"
            . "\r\nUID:201909250755-42825@test"
            . "\r\nDTSTART;20190930T080000Z"
            . "\r\nSEQUENCE:2"
            . "\r\nTRANSP:OPAQUE"
            . "\r\nSTATUS:CONFIRMED"
            . "\r\nDTEND:20190930T084500Z"
            . "\r\nLOCATION:[London] London Eye"
            . "\r\nSUMMARY:Test ICal method"
            . "\r\nATTENDEE;CN=Attendee, Test;ROLE=OPT-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP="
            . "\r\n TRUE:MAILTO:attendee-test@example.com"
            . "\r\nCLASS:PUBLIC"
            . "\r\nDESCRIPTION:Some plain text"
            . "\r\nORGANIZER;CN=\"Example, Test\":MAILTO:test@example.com"
            . "\r\nDTSTAMP:20190925T075546Z"
            . "\r\nCREATED:20190925T075709Z"
            . "\r\nLAST-MODIFIED:20190925T075546Z"
            . "\r\nEND:VEVENT"
            . "\r\nEND:VCALENDAR";
        $this->buildBody();
        $this->Mail->preSend();

        $expected = 'Content-Type: text/calendar; method=' . $expected . ';';

        self::assertStringContainsString(
            $expected,
            $this->Mail->getSentMIMEMessage(),
            'Wrong ICal method in Content-Type header'
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataICalMethod()
    {
        return [
            'Valid method: request (default)' => [
                'methodLine' => "\r\nMETHOD:REQUEST",
                'expected'   => 'REQUEST',
            ],
            'Valid method: publish' => [
                'methodLine' => "\r\nMETHOD:PUBLISH",
                'expected'   => 'PUBLISH',
            ],
            'Valid method: reply' => [
                'methodLine' => "\r\nMETHOD:REPLY",
                'expected'   => 'REPLY',
            ],
            'Valid method: add' => [
                'methodLine' => "\r\nMETHOD:ADD",
                'expected'   => 'ADD',
            ],
            'Valid method: cancel' => [
                'methodLine' => "\r\nMETHOD:CANCEL",
                'expected'   => 'CANCEL',
            ],
            'Valid method: refresh' => [
                'methodLine' => "\r\nMETHOD:REFRESH",
                'expected'   => 'REFRESH',
            ],
            'Valid method: counter' => [
                'methodLine' => "\r\nMETHOD:COUNTER",
                'expected'   => 'COUNTER',
            ],
            'Valid method: declinecounter' => [
                'methodLine' => "\r\nMETHOD:DECLINECOUNTER",
                'expected'   => 'DECLINECOUNTER',
            ],
            // Test ICal invalid method to use default (REQUEST).
            'Invalid method' => [
                'methodLine' => "\r\nMETHOD:INVALID",
                'expected'   => 'REQUEST',
            ],
            // Test ICal missing method to use default (REQUEST).
            'Missing method' => [
                'methodLine' => '',
                'expected'   => 'REQUEST',
            ],
        ];
    }

    /**
     * @dataProvider dataICalMethodProperty
     * @covers       \PHPMailer\PHPMailer\PHPMailer::getIcalPart
     *
     * @param string $methodLines The calendar-level method and any other properties.
     * @param string $eventLines  Additional event properties.
     * @param string $expected    The expected MIME method.
     * @param string $prefix      Optional byte-order mark.
     */
    public function testICalMethodProperty($methodLines, $eventLines, $expected, $prefix = '')
    {
        $this->Mail->isSMTP();
        $this->Mail->isHTML(true);
        $this->Mail->Body = '<p>Calendar update</p>';
        $this->Mail->AltBody = 'Calendar update';
        $this->Mail->Ical = $prefix . "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//PHPMailer//Test//EN\r\n"
            . $methodLines
            . "BEGIN:VEVENT\r\nUID:test@example.com\r\nDTSTAMP:20260101T000000Z\r\n"
            . "DTSTART:20260102T120000Z\r\nSUMMARY:Calendar update\r\n"
            . $eventLines
            . "END:VEVENT\r\nEND:VCALENDAR\r\n";

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringContainsString(
            'Content-Type: text/calendar; method=' . $expected . ';',
            $this->Mail->getSentMIMEMessage()
        );
        self::assertStringContainsString($this->Mail->Ical, $this->Mail->getSentMIMEMessage());
    }

    /**
     * @return array
     */
    public static function dataICalMethodProperty()
    {
        return [
            'Method in description' => [
                "METHOD:CANCEL\r\n", "DESCRIPTION:Earlier METHOD:REQUEST\r\n", 'CANCEL',
            ],
            'Similar extension property' => [
                "X-METHOD:REQUEST\r\nMETHOD:REPLY\r\n", '', 'REPLY',
            ],
            'Folded value' => ["METHOD:CA\r\n NCEL\r\n", '', 'CANCEL'],
            'Folded property name and mixed case' => ["me\r\n\tthod:RePlY\r\n", '', 'REPLY'],
            'Property parameter' => ["METHOD;X-DETAIL=\"a:METHOD:REQUEST\":CANCEL\r\n", '', 'CANCEL'],
            'Folded parameter' => ["METHOD;X-DETAIL=\r\n a:REPLY\r\n", '', 'REPLY'],
            'Folded description' => [
                "METHOD:CANCEL\r\n", "DESCRIPTION:Earlier\r\n METHOD:REQUEST\r\n", 'CANCEL',
            ],
            'Nested component property' => [
                "METHOD:CANCEL\r\n", "BEGIN:X-EXAMPLE\r\nMETHOD:REQUEST\r\nEND:X-EXAMPLE\r\n", 'CANCEL',
            ],
            'Missing method with text lookalike' => ['', "DESCRIPTION:METHOD:CANCEL\r\n", 'REQUEST'],
            'Missing method with nested property' => [
                '', "BEGIN:X-EXAMPLE\r\nMETHOD:CANCEL\r\nEND:X-EXAMPLE\r\n", 'REQUEST',
            ],
            'Invalid method with recognized prefix' => ["METHOD:CANCELLED\r\n", '', 'REQUEST'],
            'Unknown method' => ["METHOD:X-UNKNOWN\r\n", '', 'REQUEST'],
            'Unfolded mixed-case method' => ["method:CaNcEl\r\n", '', 'CANCEL'],
            'Malformed parameter with unquoted colon' => ["METHOD;X-DETAIL=a:INVALID:CANCEL\r\n", '', 'REQUEST'],
            'Malformed parameter with unclosed quote' => ["METHOD;X-DETAIL=\"a:CANCEL\r\n", '', 'REQUEST'],
            'Malformed empty parameter' => ["METHOD;:CANCEL\r\n", '', 'REQUEST'],
            'UTF-8 BOM' => ["METHOD:CANCEL\r\n", '', 'CANCEL', "\xEF\xBB\xBF"],
        ];
    }

    /**
     * The iCal part is included in every message type with an alternative part,
     * as the last part of the multipart/alternative, also when the HTML body has embedded images.
     *
     * @dataProvider dataICalInEveryAlternativeMessageType
     * @covers       \PHPMailer\PHPMailer\PHPMailer::createBody
     * @covers       \PHPMailer\PHPMailer\PHPMailer::getIcalPart
     *
     * @param bool $embedded   Whether to embed an image in the HTML body.
     * @param bool $attachment Whether to add an attachment.
     * @param int  $boundary   Index of the multipart/alternative boundary for this message type.
     */
    public function testICalInEveryAlternativeMessageType($embedded, $attachment, $boundary)
    {
        $this->Mail->isHTML(true);
        $this->Mail->Body = '<p>Invitation</p><img src="cid:logo" alt="">';
        $this->Mail->AltBody = 'Invitation';
        if ($embedded) {
            $this->Mail->addStringEmbeddedImage('GIF89a', 'logo', 'logo.gif');
        }
        if ($attachment) {
            $this->Mail->addStringAttachment('Agenda', 'agenda.txt');
        }
        $this->Mail->Ical = file_get_contents(dirname(__DIR__) . '/Fixtures/ICalTest/invitation.ics');

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        $boundaries = $this->Mail->getBoundaries();
        $alternative = preg_quote($boundaries[$boundary], '/');

        self::assertSame(1, substr_count($message, 'Content-Type: text/calendar; method=REQUEST;'));
        self::assertMatchesRegularExpression(
            '/--' . $alternative . '\r\nContent-Type: text\/calendar; method=REQUEST;.*?BEGIN:VCALENDAR.*?\r\n--'
                . $alternative . '--/s',
            $message,
            'The iCal part must be the last part of the multipart/alternative'
        );
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataICalInEveryAlternativeMessageType()
    {
        return [
            'alt'               => [false, false, 1],
            'alt_attach'        => [false, true, 2],
            'alt_inline'        => [true, false, 1],
            'alt_inline_attach' => [true, true, 2],
        ];
    }

    /**
     * A calendar with a line that is too long for SMTP is sent as quoted-printable, like the body parts.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::getIcalPart
     */
    public function testICalWithLongLineIsQuotedPrintable()
    {
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->Body = '<p>Invitation</p>';
        $this->Mail->AltBody = 'Invitation';
        $ical = "BEGIN:VCALENDAR\nMETHOD:REQUEST\nDESCRIPTION:" . str_repeat('Привет ', 100) . "\nEND:VCALENDAR\n";
        $this->Mail->Ical = $ical;

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();

        self::assertFalse(PHPMailer::hasLineLongerThanMax($message), 'The message has a line that is too long');
        self::assertSame(
            1,
            preg_match(
                '/Content-Type: text\/calendar; method=REQUEST; charset=utf-8\r\n'
                    . 'Content-Transfer-Encoding: quoted-printable\r\n\r\n(.*?END:VCALENDAR\r\n)/s',
                $message,
                $matches
            ),
            'The calendar part is not quoted-printable'
        );
        self::assertSame(
            PHPMailer::normalizeBreaks($ical, "\r\n"),
            quoted_printable_decode($matches[1])
        );
    }
}
