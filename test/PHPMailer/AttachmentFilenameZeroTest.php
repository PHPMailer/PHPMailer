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

use PHPMailer\Test\PreSendTestCase;

/**
 * Test attachments whose file name is "0".
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::attachAll
 */
final class AttachmentFilenameZeroTest extends PreSendTestCase
{
    /**
     * A string attachment named "0" keeps its file name.
     */
    public function testStringAttachmentNamedZeroKeepsFilename()
    {
        $this->Mail->Body = 'Test';
        self::assertTrue($this->Mail->addStringAttachment('data', '0', 'base64', 'text/plain'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Content-Type: text/plain; name=0', $message);
        self::assertStringContainsString('Content-Disposition: attachment; filename=0', $message);
    }

    /**
     * A file attachment given the name "0" keeps that file name.
     */
    public function testFileAttachmentNamedZeroKeepsFilename()
    {
        $this->Mail->Body = 'Test';
        self::assertTrue($this->Mail->addAttachment(__FILE__, '0'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('; name=0', $message);
        self::assertStringContainsString('Content-Disposition: attachment; filename=0', $message);
    }
}
