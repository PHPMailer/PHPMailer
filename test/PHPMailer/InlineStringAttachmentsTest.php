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
 * Test string attachments that are given the 'inline' disposition.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::attachAll
 */
final class InlineStringAttachmentsTest extends PreSendTestCase
{
    /**
     * Every inline string attachment is in the message, not only the first one.
     */
    public function testAllInlineStringAttachmentsAreAttached()
    {
        $this->Mail->Body = 'Test';
        self::assertTrue(
            $this->Mail->addStringAttachment('First', 'a.txt', PHPMailer::ENCODING_BASE64, 'text/plain', 'inline')
        );
        self::assertTrue(
            $this->Mail->addStringAttachment('Second', 'b.txt', PHPMailer::ENCODING_BASE64, 'text/plain', 'inline')
        );
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Content-Disposition: inline; filename=a.txt', $message);
        self::assertStringContainsString(base64_encode('First'), $message);
        self::assertStringContainsString('Content-Disposition: inline; filename=b.txt', $message);
        self::assertStringContainsString(base64_encode('Second'), $message);
    }

    /**
     * An inline string attachment has no content ID, as it was not given one.
     */
    public function testInlineStringAttachmentHasNoContentId()
    {
        $this->Mail->Body = 'Test';
        $this->Mail->addStringAttachment('First', 'a.txt', PHPMailer::ENCODING_BASE64, 'text/plain', 'inline');
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertStringNotContainsString('Content-ID:', $this->Mail->getSentMIMEMessage());
    }

    /**
     * Embedded images with the same content ID are still only attached once.
     */
    public function testRepeatedContentIdIsAttachedOnce()
    {
        $this->Mail->Body = 'Test';
        $this->Mail->addStringEmbeddedImage('First', 'logo', 'a.png', PHPMailer::ENCODING_BASE64, 'image/png');
        $this->Mail->addStringEmbeddedImage('Second', 'logo', 'b.png', PHPMailer::ENCODING_BASE64, 'image/png');
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $message = $this->Mail->getSentMIMEMessage();
        self::assertSame(1, substr_count($message, 'Content-ID: <logo>'));
        self::assertStringNotContainsString(base64_encode('Second'), $message);
    }
}
