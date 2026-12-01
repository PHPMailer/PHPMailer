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
 * Test how preSend() decides whether the message body is empty.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 */
final class PreSendEmptyBodyTest extends PreSendTestCase
{
    /**
     * A body of "0" is not empty and must be accepted.
     */
    public function testBodyOfZeroIsNotEmpty()
    {
        $this->Mail->Subject = 'Zero body';
        $this->Mail->Body = '0';

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringEndsWith(
            PHPMailer::getLE() . '0' . PHPMailer::getLE(),
            $this->Mail->getSentMIMEMessage()
        );
    }

    /**
     * An empty body is still refused unless AllowEmpty is set.
     */
    public function testEmptyBodyIsRefused()
    {
        $this->Mail->Subject = 'Empty body';
        $this->Mail->Body = '';

        self::assertFalse($this->Mail->preSend());

        $this->Mail->AllowEmpty = true;
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
    }
}
