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
 * Test that a message is not sent without its content when its body can't be created and exceptions are disabled.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 * @covers \PHPMailer\PHPMailer\PHPMailer::createBody
 */
final class PreSendWithoutExceptionsTest extends PreSendTestCase
{
    /**
     * Whether or not to initialize the PHPMailer object to throw exceptions.
     *
     * @var bool|null
     */
    const USE_EXCEPTIONS = false;

    /**
     * Test that preSend() fails when an attached file has gone since it was added.
     */
    public function testMissingAttachment()
    {
        $file = tempnam(sys_get_temp_dir(), 'attach');
        $this->Mail->Body = 'Hello';
        self::assertTrue($this->Mail->addAttachment($file), $this->Mail->ErrorInfo);
        unlink($file);

        self::assertFalse($this->Mail->preSend(), 'Message without its content was accepted');
        self::assertSame('File Error: Could not open file: ' . $file, $this->Mail->ErrorInfo);
    }

    /**
     * Test that preSend() fails when the message can't be signed.
     *
     * @requires extension openssl
     */
    public function testSigningFailure()
    {
        $this->Mail->Body = 'Hello';
        $this->Mail->sign('missing-cert.pem', 'missing-key.pem', '');

        self::assertFalse($this->Mail->preSend(), 'Message without its content was accepted');
        self::assertStringStartsWith('Signing Error: ', $this->Mail->ErrorInfo);
    }

    /**
     * Test that preSend() fails when an IDN address, which is only validated when sending, is invalid.
     *
     * @requires extension mbstring
     * @requires function idn_to_ascii
     */
    public function testInvalidQueuedAddress()
    {
        $this->Mail->CharSet = 'utf-8';
        $this->Mail->Body = 'Hello';
        self::assertTrue($this->Mail->addAddress('joe@müller,de'), $this->Mail->ErrorInfo);

        self::assertFalse($this->Mail->preSend(), 'Message without its content was accepted');
        self::assertSame('Invalid address:  (to): joe@müller,de', $this->Mail->ErrorInfo);
    }
}
