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
use PHPMailer\Test\TestCase;

/**
 * Test that SMTPUTF8 is used whenever an address in the message has a Unicode local part.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 */
final class SMTPUTF8DetectionTest extends TestCase
{
    /**
     * @var string
     */
    private $validator;

    /**
     * Start every test with an instance that only has ASCII addresses.
     */
    protected function set_up()
    {
        parent::set_up();
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }
        //addAnAddress() switches the static validator to 'eai' when it sees UTF-8
        $this->validator = PHPMailer::$validator;
        $this->Mail = new PHPMailer(true);
        $this->Mail->isSMTP();
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->setFrom('from@example.com');
        $this->Mail->Subject = 'Test';
        $this->Mail->Body = 'Test';
    }

    /**
     * Restore the static validator.
     */
    protected function tear_down()
    {
        PHPMailer::$validator = $this->validator;
        parent::tear_down();
    }

    /**
     * A recipient with a Unicode local part and an IDN domain is queued until preSend(),
     * and must still switch on SMTPUTF8.
     */
    public function testQueuedRecipientWithUnicodeLocalPartNeedsSMTPUTF8()
    {
        self::assertTrue($this->Mail->addAddress('jörg@exämple.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertTrue($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 not used for a queued Unicode local part');
        self::assertSame([['jörg@exämple.com', '']], $this->Mail->getToAddresses());
    }

    /**
     * Same for a queued Reply-To address.
     */
    public function testQueuedReplyToWithUnicodeLocalPartNeedsSMTPUTF8()
    {
        $this->Mail->addAddress('to@example.com');
        self::assertTrue($this->Mail->addReplyTo('jörg@exämple.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertTrue($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 not used for a queued Unicode Reply-To');
    }

    /**
     * A Reply-To address with an ASCII domain is not queued, but its Unicode local part
     * still appears in the headers.
     */
    public function testReplyToWithUnicodeLocalPartNeedsSMTPUTF8()
    {
        $this->Mail->addAddress('to@example.com');
        self::assertTrue($this->Mail->addReplyTo('jörg@example.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertTrue($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 not used for a Unicode Reply-To');
    }

    /**
     * The envelope sender is sent in MAIL FROM, which needs SMTPUTF8 for a Unicode local part.
     */
    public function testSenderWithUnicodeLocalPartNeedsSMTPUTF8()
    {
        PHPMailer::$validator = 'eai';
        $this->Mail->addAddress('to@example.com');
        $this->Mail->Sender = 'jörg@example.com';
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertTrue($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 not used for a Unicode envelope sender');
    }

    /**
     * The Disposition-Notification-To header carries ConfirmReadingTo as it is.
     */
    public function testConfirmReadingToWithUnicodeLocalPartNeedsSMTPUTF8()
    {
        PHPMailer::$validator = 'eai';
        $this->Mail->addAddress('to@example.com');
        $this->Mail->ConfirmReadingTo = 'jörg@example.com';
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertTrue($this->Mail->needsSMTPUTF8(), 'SMTPUTF8 not used for a Unicode ConfirmReadingTo');
    }

    /**
     * Queued addresses that only have an IDN domain are punycoded and don't need SMTPUTF8.
     */
    public function testQueuedIdnDomainOnlyDoesNotNeedSMTPUTF8()
    {
        self::assertTrue($this->Mail->addAddress('joerg@exämple.com'));
        self::assertTrue($this->Mail->addReplyTo('reply@exämple.com'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertFalse($this->Mail->needsSMTPUTF8());
        self::assertSame([['joerg@xn--exmple-cua.com', '']], $this->Mail->getToAddresses());
    }
}
