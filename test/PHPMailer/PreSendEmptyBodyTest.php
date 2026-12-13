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
     * Test that a body which is empty is refused, unless AllowEmpty is set.
     *
     * @dataProvider dataEmptyBody
     *
     * @param mixed $body The value for the Body property.
     */
    public function testEmptyBodyIsRefused($body)
    {
        $this->Mail->Subject = 'Empty body';
        $this->Mail->Body = $body;

        self::assertFalse($this->Mail->preSend(), 'An empty body was not refused');
        self::assertSame('Message body empty', $this->Mail->ErrorInfo);
    }

    /**
     * Test that an empty body is accepted when AllowEmpty is set.
     */
    public function testEmptyBodyIsAcceptedWithAllowEmpty()
    {
        $this->Mail->Subject = 'Empty body';
        $this->Mail->Body = '';
        $this->Mail->AllowEmpty = true;

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
    }

    /**
     * Test that a body which is not empty is accepted, including the string "0".
     *
     * @dataProvider dataNonEmptyBody
     *
     * @param string $body The value for the Body property.
     */
    public function testNonEmptyBodyIsAccepted($body)
    {
        $this->Mail->Subject = 'Body that is not empty';
        $this->Mail->Body = $body;

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertStringContainsString($body, $this->Mail->getSentMIMEMessage());
    }

    /**
     * @covers \PHPMailer\PHPMailer\PHPMailer::alternativeExists
     * @covers \PHPMailer\PHPMailer\PHPMailer::msgHTML
     */
    public function testZeroAlternativeBodyIsPreserved()
    {
        $this->Mail->isSMTP();
        $this->Mail->msgHTML('<p>0</p>');

        self::assertSame('0', $this->Mail->AltBody);
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('multipart/alternative', $message);
        self::assertStringContainsString("\r\n\r\n0\r\n", $message);
    }

    /**
     * @covers \PHPMailer\PHPMailer\PHPMailer::alternativeExists
     * @dataProvider dataEmptyBody
     *
     * @param mixed $body The value for the AltBody property.
     */
    public function testEmptyAlternativeBodyIsIgnored($body)
    {
        $this->Mail->AltBody = $body;

        self::assertFalse($this->Mail->alternativeExists());
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataEmptyBody()
    {
        return [
            'empty string' => [''],
            'null'         => [null],
            'false'        => [false],
            'integer 0'    => [0],
            'float 0.0'    => [0.0],
            'empty array'  => [[]],
        ];
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataNonEmptyBody()
    {
        return [
            'string "0"'    => ['0'],
            'string "00"'   => ['00'],
            'string "0.0"'  => ['0.0'],
            'one character' => ['a'],
            'text'          => ['Hello World'],
        ];
    }
}
