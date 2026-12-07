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
 * Test that a message with an alternative body does not change the content type of the next message.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 */
final class ContentTypeReuseTest extends PreSendTestCase
{
    /**
     * A message with an alternative body is multipart/alternative, and leaves the ContentType property alone.
     */
    public function testAlternativeBodyDoesNotChangeContentType()
    {
        $this->Mail->isHTML(true);
        $this->Mail->Body = '<p>First</p>';
        $this->Mail->AltBody = 'First';

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringContainsString(
            'Content-Type: multipart/alternative;' . PHPMailer::getLE() . ' boundary="',
            $this->Mail->getSentMIMEMessage()
        );
        self::assertSame(PHPMailer::CONTENT_TYPE_TEXT_HTML, $this->Mail->ContentType);
    }

    /**
     * A message without an alternative body, sent after one that had one, has the content type that was asked for.
     */
    public function testMessageAfterAlternativeBodyKeepsItsContentType()
    {
        $this->Mail->isHTML(true);
        $this->Mail->Body = '<p>First</p>';
        $this->Mail->AltBody = 'First';
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $this->Mail->Body = '<p>Second</p>';
        $this->Mail->AltBody = '';
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Content-Type: text/html; charset=', $message);
        self::assertStringNotContainsString('multipart/alternative', $message);
    }

    /**
     * The same goes for the body part of a later message with an attachment.
     */
    public function testAttachmentMessageAfterAlternativeBodyKeepsItsContentType()
    {
        $this->Mail->isHTML(true);
        $this->Mail->Body = '<p>First</p>';
        $this->Mail->AltBody = 'First';
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $this->Mail->Body = '<p>Second</p>';
        $this->Mail->AltBody = '';
        $this->Mail->addStringAttachment('Attachment', 'file.txt');
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Content-Type: text/html; charset=', $message);
        self::assertStringNotContainsString('multipart/alternative', $message);
    }
}
