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

use PHPMailer\Test\TestCase;

/**
 * Test the list of individual recipients built when SingleTo is enabled.
 */
final class SingleToTest extends TestCase
{
    /**
     * Read the protected list of recipients that sendmailSend() iterates over.
     *
     * @return array
     */
    private function getSingleToArray()
    {
        $reader = \Closure::bind(
            function () {
                return $this->{'SingleToArray'};
            },
            $this->Mail,
            get_class($this->Mail)
        );

        return $reader();
    }

    /**
     * Reusing one instance for several messages must not accumulate earlier recipients.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createHeader
     */
    public function testSingleToListDoesNotAccumulateAcrossMessages()
    {
        $this->Mail->isSendmail();
        $this->Mail->SingleTo = true;
        $this->Mail->Subject = 'SingleTo';
        $this->Mail->Body = 'Body';
        $this->Mail->clearAllRecipients();

        $this->Mail->addAddress('first@example.com');
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertSame(['first@example.com'], $this->getSingleToArray());

        $this->Mail->clearAddresses();
        $this->Mail->addAddress('second@example.com');
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertSame(['second@example.com'], $this->getSingleToArray());
    }

    /**
     * Preparing the same message twice must not duplicate its recipients.
     *
     * @covers \PHPMailer\PHPMailer\PHPMailer::createHeader
     */
    public function testSingleToListDoesNotDuplicateRecipients()
    {
        $this->Mail->isSendmail();
        $this->Mail->SingleTo = true;
        $this->Mail->Subject = 'SingleTo';
        $this->Mail->Body = 'Body';
        $this->Mail->clearAllRecipients();
        $this->Mail->addAddress('one@example.com');
        $this->Mail->addAddress('two@example.com');

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertSame(['one@example.com', 'two@example.com'], $this->getSingleToArray());
    }
}
