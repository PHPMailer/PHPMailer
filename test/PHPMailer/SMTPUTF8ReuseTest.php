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
 * Test that the need for SMTPUTF8 is decided for each message.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 */
final class SMTPUTF8ReuseTest extends PreSendTestCase
{
    /**
     * A message to ASCII addresses does not need SMTPUTF8 because an earlier message on the same instance did.
     */
    public function testSMTPUTF8IsNotKeptForTheNextMessage()
    {
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        $validator = PHPMailer::$validator;
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->Subject = 'Grüße';
        $this->Mail->Body = 'Test';

        self::assertTrue($this->Mail->addAddress('jörg@example.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        self::assertTrue($this->Mail->needsSMTPUTF8());
        self::assertStringContainsString('Subject: Grüße', $this->Mail->getSentMIMEMessage());

        $this->Mail->clearAllRecipients();
        self::assertTrue($this->Mail->addAddress('somebody@example.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        PHPMailer::$validator = $validator;

        self::assertFalse($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 was kept from the previous message');
        self::assertStringContainsString('Subject: =?utf-8?', $this->Mail->getSentMIMEMessage());
    }
}
