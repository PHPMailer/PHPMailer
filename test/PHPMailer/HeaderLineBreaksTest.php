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
