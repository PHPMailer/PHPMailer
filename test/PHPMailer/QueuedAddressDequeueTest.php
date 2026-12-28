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
 * Test that dequeuing IDN addresses in preSend() preserves recipients
 * even when the same address is also queued as Reply-To.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::preSend
 */
final class QueuedAddressDequeueTest extends TestCase
{
    /**
     * Prepare a fresh PHPMailer instance for each test.
     */
    protected function set_up()
    {
        parent::set_up();
        if (!PHPMailer::idnSupported()) {
            self::markTestSkipped('Both intl and mbstring extensions are required.');
        }

        $this->Mail = new PHPMailer(true);
        $this->Mail->isSMTP();
        $this->Mail->CharSet = PHPMailer::CHARSET_UTF8;
        $this->Mail->setFrom('from@example.com');
        $this->Mail->Subject = 'Test';
        $this->Mail->Body = 'Test';
    }

    /**
     * An IDN To recipient must not be dropped when the same address is also added as Reply-To.
     */
    public function testSameIdnAddressInToAndReplyTo()
    {
        self::assertTrue($this->Mail->addAddress('info@exämple.com', 'Recipient Name'));
        self::assertTrue($this->Mail->addReplyTo('info@exämple.com', 'Reply Name'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertSame(
            [['info@xn--exmple-cua.com', 'Recipient Name']],
            $this->Mail->getToAddresses(),
            'IDN To address was dropped when also present in Reply-To'
        );
        self::assertSame(
            [['info@xn--exmple-cua.com', 'Reply Name']],
            $this->Mail->getReplyToAddresses(),
            'IDN Reply-To address was not added'
        );

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('To: Recipient Name <info@xn--exmple-cua.com>', $message);
        self::assertStringContainsString('Reply-To: Reply Name <info@xn--exmple-cua.com>', $message);
    }

    /**
     * An IDN Cc recipient must not be silently dropped when another recipient exists
     * and the same address is also added as Reply-To.
     */
    public function testSameIdnAddressInCcAndReplyTo()
    {
        self::assertTrue($this->Mail->addAddress('other@example.com'));
        self::assertTrue($this->Mail->addCC('cc@exämple.com', 'CC Name'));
        self::assertTrue($this->Mail->addReplyTo('cc@exämple.com', 'Reply Name'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertSame(
            [['cc@xn--exmple-cua.com', 'CC Name']],
            $this->Mail->getCcAddresses(),
            'IDN Cc address was silently dropped when also present in Reply-To'
        );
        self::assertSame(
            [['cc@xn--exmple-cua.com', 'Reply Name']],
            $this->Mail->getReplyToAddresses(),
            'IDN Reply-To address was not added'
        );

        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Cc: CC Name <cc@xn--exmple-cua.com>', $message);
        self::assertStringContainsString('Reply-To: Reply Name <cc@xn--exmple-cua.com>', $message);
    }

    /**
     * An IDN Bcc recipient must not be dropped when the same address is also added as Reply-To.
     */
    public function testSameIdnAddressInBccAndReplyTo()
    {
        self::assertTrue($this->Mail->addBCC('bcc@exämple.com', 'BCC Name'));
        self::assertTrue($this->Mail->addReplyTo('bcc@exämple.com', 'Reply Name'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertSame(
            [['bcc@xn--exmple-cua.com', 'BCC Name']],
            $this->Mail->getBccAddresses(),
            'IDN Bcc address was dropped when also present in Reply-To'
        );
        self::assertSame(
            [['bcc@xn--exmple-cua.com', 'Reply Name']],
            $this->Mail->getReplyToAddresses(),
            'IDN Reply-To address was not added'
        );
    }

    /**
     * In SMTPUTF8 mode, a queued Unicode recipient must not be dropped when also added as Reply-To.
     */
    public function testSameIdnAddressWithUnicodeLocalPartInToAndReplyTo()
    {
        self::assertTrue($this->Mail->addAddress('jörg@exämple.com', 'To Name'));
        self::assertTrue($this->Mail->addReplyTo('jörg@exämple.com', 'Reply Name'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertTrue($this->Mail->needsSMTPUTF8());
        self::assertSame(
            [['jörg@exämple.com', 'To Name']],
            $this->Mail->getToAddresses(),
            'Queued Unicode To address was dropped when also present in Reply-To'
        );
        self::assertSame(
            [['jörg@exämple.com', 'Reply Name']],
            $this->Mail->getReplyToAddresses(),
            'Queued Unicode Reply-To address was not added'
        );
    }

    /**
     * Adding Reply-To before the matching IDN recipient must keep both addresses.
     */
    public function testReplyToAddedBeforeSameIdnRecipient()
    {
        self::assertTrue($this->Mail->addReplyTo('info@exämple.com', 'Reply Name'));
        self::assertTrue($this->Mail->addAddress('info@exämple.com', 'Recipient Name'));
        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);

        self::assertSame([['info@xn--exmple-cua.com', 'Recipient Name']], $this->Mail->getToAddresses());
        self::assertSame([['info@xn--exmple-cua.com', 'Reply Name']], $this->Mail->getReplyToAddresses());
    }
}
