<?php

/**
 * PHPMailer - PHP email transport unit tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @copyright 2012 - 2026 Marcus Bointon
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test\PHPMailer;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\Test\PreSendTestCase;

/**
 * Test S/MIME encryption, on its own and together with S/MIME signing and DKIM.
 *
 * Messages are only built (preSend()), never sent. They are decrypted and verified with openssl,
 * and DKIM signatures are checked with a canonicalization written independently of PHPMailer's own.
 *
 * @group smime
 *
 * @requires PHP 8.0
 * @requires extension openssl
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::encrypt
 * @covers \PHPMailer\PHPMailer\PHPMailer::encryptBody
 * @covers \PHPMailer\PHPMailer\PHPMailer::getEncryptionCertificates
 */
final class SMIMEEncryptionTest extends PreSendTestCase
{
    /**
     * Whether or not to initialize the PHPMailer object to throw exceptions.
     *
     * @var bool|null
     */
    const USE_EXCEPTIONS = true;

    /**
     * Temporary files to remove after each test.
     *
     * @var string[]
     */
    private $tempFiles = [];

    /**
     * Run after each test is completed.
     */
    protected function tear_down()
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tear_down();
    }

    /**
     * Encrypted messages decrypt to the original content, with every line break mode PHPMailer uses.
     *
     * @dataProvider dataMailers
     *
     * @param string $mailer The Mailer to build the message for.
     */
    public function testEncryptedMessageDecrypts($mailer)
    {
        $recipient = $this->makeCertificate('somebody@example.com');
        $this->Mail->Mailer = $mailer;
        $this->Mail->isHTML(true);
        $this->Mail->Subject = 'Encryption test';
        $this->Mail->Body = '<p>This message is <strong>S/MIME encrypted</strong>.</p>';
        $this->Mail->AltBody = "This message is S/MIME encrypted.\n.A line starting with a dot.";
        $this->Mail->addStringAttachment('Attachment content', 'attachment.txt');
        $this->Mail->encrypt($recipient['cert']);

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();

        self::assertStringContainsString('smime-type=enveloped-data', $message);
        self::assertStringNotContainsString('S/MIME encrypted', $message, 'Content visible in the encrypted message');
        self::assertStringNotContainsString('attachment.txt', $message, 'Attachment name visible');
        self::assertSame(1, substr_count($message, 'MIME-Version:'), 'There must be exactly one MIME-Version header');
        if (PHPMailer::CRLF === PHPMailer::getLE()) {
            self::assertSame(0, preg_match_all("/(?<!\r)\n/", $message), 'Message contains bare line feeds');
        }

        $decrypted = $this->decrypt($message, $recipient);
        self::assertStringContainsString('multipart/mixed', $decrypted);
        self::assertStringContainsString('This message is S/MIME encrypted.', $decrypted);
        self::assertStringContainsString('<strong>S/MIME encrypted</strong>', $decrypted);
        self::assertStringContainsString('attachment.txt', $decrypted);
        self::assertStringContainsString(base64_encode('Attachment content'), $decrypted);
    }

    /**
     * Data provider: Mailers with CRLF (smtp, and mail on PHP 8) and LF (sendmail) line breaks.
     *
     * @return array
     */
    public static function dataMailers()
    {
        return [
            'SMTP'     => ['smtp'],
            'mail()'   => ['mail'],
            'sendmail' => ['sendmail'],
        ];
    }

    /**
     * A signed and encrypted message is signed first, then encrypted, and the signature survives.
     *
     * @dataProvider dataMailers
     *
     * @param string $mailer The Mailer to build the message for.
     */
    public function testSignedThenEncrypted($mailer)
    {
        $recipient = $this->makeCertificate('somebody@example.com');
        $signer = $this->makeCertificate('unit_test@phpmailer.example.com');
        $this->Mail->Mailer = $mailer;
        $this->Mail->Subject = 'S/MIME signed and encrypted';
        $this->Mail->Body = 'This message is S/MIME signed and encrypted.';
        $this->Mail->addStringAttachment('Attachment content', 'attachment.txt');
        $this->Mail->sign($signer['certfile'], $signer['keyfile'], '');
        $this->Mail->encrypt([$recipient['cert']]);

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('smime-type=enveloped-data', $message, 'Outer layer must be encrypted');
        self::assertStringNotContainsString('multipart/signed', $message, 'Signature must be inside the encryption');

        $decrypted = $this->decrypt($message, $recipient);
        self::assertStringContainsString('multipart/signed', $decrypted);
        self::assertStringContainsString('This message is S/MIME signed and encrypted.', $decrypted);

        $signed = $this->tempFile($decrypted);
        $content = $this->tempFile('');
        self::assertTrue(
            openssl_pkcs7_verify($signed, 0, $this->tempFile(''), [$signer['certfile']], $signer['certfile'], $content),
            'Signature inside the encrypted message does not verify: ' . openssl_error_string()
        );
        self::assertStringContainsString('attachment.txt', file_get_contents($content));
    }

    /**
     * DKIM signs the outer, encrypted message, and the signature verifies.
     *
     * @dataProvider dataDKIM
     *
     * @param bool   $sign    Whether to S/MIME sign the message.
     * @param bool   $encrypt Whether to S/MIME encrypt the message.
     * @param string $mailer  The Mailer to build the message for.
     */
    public function testDKIMCoversTheFinalMessage($sign, $encrypt, $mailer)
    {
        $recipient = $this->makeCertificate('somebody@example.com');
        $signer = $this->makeCertificate('unit_test@phpmailer.example.com');
        $this->Mail->Mailer = $mailer;
        $this->Mail->Subject = 'S/MIME and DKIM';
        $this->Mail->Body = "This message has a DKIM signature.\r\n.A line starting with a dot.";
        $this->Mail->addStringAttachment('Attachment content', 'attachment.txt');
        if ($sign) {
            $this->Mail->sign($signer['certfile'], $signer['keyfile'], '');
        }
        if ($encrypt) {
            $this->Mail->encrypt($recipient['cert']);
        }
        $this->Mail->DKIM_domain = 'example.com';
        $this->Mail->DKIM_selector = 'phpmailer';
        $this->Mail->DKIM_private = $signer['keyfile'];

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        $details = openssl_pkey_get_details(openssl_pkey_get_private($signer['key']));
        $this->assertDKIMVerifies($message, $details['key']);

        //A changed byte in the body must break the signature, or the check proves nothing
        $crlf = PHPMailer::normalizeBreaks($message, "\r\n");
        $tampered = preg_replace('/\r\n\r\n([A-Za-z0-9+\/])/', "\r\n\r\nX", $crlf, 1);
        self::assertNotSame($crlf, $tampered);
        self::assertFalse($this->dkimVerifies($tampered, $details['key']), 'DKIM check accepted a changed message');
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataDKIM()
    {
        $data = [];
        foreach (['smtp', 'mail'] as $mailer) {
            $data['Encrypted, ' . $mailer] = [false, true, $mailer];
            $data['Signed and encrypted, ' . $mailer] = [true, true, $mailer];
            $data['Signed only, ' . $mailer] = [true, false, $mailer];
        }

        return $data;
    }

    /**
     * Every recipient, including Cc and Bcc, needs a certificate; otherwise nothing is built.
     *
     * @dataProvider dataRecipientKinds
     *
     * @param string $kind The kind of extra recipient without a certificate.
     */
    public function testRecipientWithoutCertificateIsAnError($kind)
    {
        $recipient = $this->makeCertificate('somebody@example.com');
        $this->Mail->{'add' . $kind}('nocert@example.com');
        $this->Mail->Body = 'Secret content';
        $this->Mail->encrypt($recipient['cert']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('No encryption certificate for recipient: nocert@example.com');
        $this->Mail->preSend();
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataRecipientKinds()
    {
        return [
            'To'  => ['Address'],
            'Cc'  => ['CC'],
            'Bcc' => ['BCC'],
        ];
    }

    /**
     * Without exceptions, a failure returns false and leaves no message behind, never an unencrypted one.
     */
    public function testFailureWithoutExceptionsNeverLeavesPlaintext()
    {
        $mail = new PHPMailer(false);
        $mail->setFrom('unit_test@phpmailer.example.com');
        $mail->addAddress('somebody@example.com');
        $mail->Body = 'Secret content';
        $mail->encrypt('-----BEGIN CERTIFICATE-----' . "\nnot a certificate\n" . '-----END CERTIFICATE-----');

        self::assertFalse($mail->preSend());
        self::assertStringContainsString('Invalid, expired or unusable encryption certificate', $mail->ErrorInfo);
        self::assertStringNotContainsString('Secret content', $mail->getSentMIMEMessage());
        self::assertFalse($mail->send());
    }

    /**
     * Expired certificates are rejected.
     * The fixture expired on 2 January 2020; recent PHP versions refuse to make one with negative days.
     */
    public function testExpiredCertificateIsRejected()
    {
        $this->Mail->Body = 'Secret content';
        $this->Mail->encrypt(dirname(__DIR__) . '/Fixtures/smime_expired_cert.pem');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid, expired or unusable encryption certificate');
        $this->Mail->preSend();
    }

    /**
     * A certificate whose key usage does not allow encryption is rejected.
     */
    public function testSigningOnlyCertificateIsRejected()
    {
        $signingOnly = $this->makeCertificate('somebody@example.com', 1, 'smime_signing_only');
        $this->Mail->Body = 'Secret content';
        $this->Mail->encrypt($signingOnly['cert']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid, expired or unusable encryption certificate');
        $this->Mail->preSend();
    }

    /**
     * A missing certificate file is an error that names the file.
     */
    public function testMissingCertificateFileIsRejected()
    {
        $this->Mail->Body = 'Secret content';
        $this->Mail->encrypt('/nonexistent/recipient.pem');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('/nonexistent/recipient.pem');
        $this->Mail->preSend();
    }

    /**
     * Certificates are matched by the subject's emailAddress, by a subjectAltName email, or by an explicit key,
     * case-insensitively, and can be given as files or PEM strings.
     */
    public function testCertificateMatching()
    {
        $subject = $this->makeCertificate('somebody@example.com');
        $san = $this->makeCertificate(null, 1, 'smime_san_email');
        $keyed = $this->makeCertificate(null);
        $this->Mail->addCC('SAN@Example.com');
        $this->Mail->addBCC('keyed@example.com');
        $this->Mail->Body = 'Secret content';
        $this->Mail->encrypt([
            $subject['certfile'],
            $san['cert'],
            'keyed@example.com' => $keyed['certfile'],
        ]);

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        foreach ([$subject, $san, $keyed] as $recipient) {
            self::assertStringContainsString('Secret content', $this->decrypt($message, $recipient));
        }
    }

    /**
     * EC certificates work (key agreement, which needs CMS); an EC certificate without key agreement is rejected.
     */
    public function testECCertificate()
    {
        $ec = $this->makeCertificate('somebody@example.com', 1, 'smime_ec', true);
        $this->Mail->Body = 'Secret content';
        $this->Mail->encrypt($ec['cert']);

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Secret content', $this->decrypt($message, $ec));

        $this->Mail->encrypt($this->makeCertificate('somebody@example.com', 1, 'smime_ec_no_agreement', true)['cert']);
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid, expired or unusable encryption certificate');
        $this->Mail->preSend();
    }

    /**
     * The cipher can be chosen.
     */
    public function testCipherCanBeChosen()
    {
        $recipient = $this->makeCertificate('somebody@example.com');
        $this->Mail->Body = 'Secret content';
        $this->Mail->encrypt($recipient['cert'], OPENSSL_CIPHER_AES_128_CBC);

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Secret content', $this->decrypt($message, $recipient));
    }

    /**
     * An empty certificate list switches encryption off again.
     */
    public function testEmptyListSwitchesEncryptionOff()
    {
        $recipient = $this->makeCertificate('somebody@example.com');
        $this->Mail->Body = 'Plain content';
        $this->Mail->encrypt($recipient['cert']);
        $this->Mail->encrypt([]);

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Plain content', $message);
        self::assertStringNotContainsString('pkcs7', $message);
    }

    /**
     * Make a self-signed certificate and its key.
     *
     * @param string|null $email   The emailAddress in the subject, or null for none.
     * @param int         $days    Validity in days.
     * @param string|null $section Extensions section in the test openssl.cnf.
     * @param bool        $ec      Whether to make an EC (P-256) key instead of RSA.
     *
     * @return array cert, key (PEM strings), certfile, keyfile (paths)
     */
    private function makeCertificate($email, $days = 1, $section = null, $ec = false)
    {
        $dn = ['commonName' => 'PHPMailer S/MIME test'];
        if (null !== $email) {
            $dn['emailAddress'] = $email;
        }
        $config = $this->getKeyConfig();
        if (null !== $section) {
            $config['x509_extensions'] = $section;
        }
        if ($ec) {
            $config['private_key_type'] = OPENSSL_KEYTYPE_EC;
            $config['curve_name'] = 'prime256v1';
            $key = openssl_pkey_new($config);
            $csr = openssl_csr_new($dn, $key, $config);
        } else {
            $key = $this->makeKey();
            $csr = $this->makeCsr($dn, $key);
        }
        //A unique serial number: decryption finds its recipient info by issuer and serial number
        $x509 = openssl_csr_sign($csr, null, $key, $days, $config, mt_rand(1, 2147483647));
        openssl_x509_export($x509, $cert);
        $this->exportKey($key, $keyPem);

        return [
            'cert'     => $cert,
            'key'      => $keyPem,
            'certfile' => $this->tempFile($cert),
            'keyfile'  => $this->tempFile($keyPem),
        ];
    }

    /**
     * Write a temporary file that is removed after the test.
     *
     * @param string $content
     *
     * @return string The file path.
     */
    private function tempFile($content)
    {
        $file = tempnam(sys_get_temp_dir(), 'smimetest');
        file_put_contents($file, $content);
        $this->tempFiles[] = $file;

        return $file;
    }

    /**
     * Decrypt a message with openssl.
     *
     * @param string $message
     * @param array  $recipient As returned by makeCertificate().
     *
     * @return string The decrypted MIME entity.
     */
    private function decrypt($message, array $recipient)
    {
        $in = $this->tempFile($message);
        $out = $this->tempFile('');
        self::assertTrue(
            // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions, PHPCompatibility.Constants.NewConstants -- PHP 8.0+ test.
            openssl_cms_decrypt($in, $out, $recipient['cert'], $recipient['key'], OPENSSL_ENCODING_SMIME),
            'Decryption failed: ' . openssl_error_string()
        );

        return file_get_contents($out);
    }

    /**
     * Assert that a message has a valid DKIM signature.
     *
     * @param string $message
     * @param string $publicKey PEM public key.
     */
    private function assertDKIMVerifies($message, $publicKey)
    {
        self::assertTrue($this->dkimVerifies($message, $publicKey), 'DKIM signature does not verify');
    }

    /**
     * Check a relaxed/simple rsa-sha256 DKIM signature (RFC 6376) without using PHPMailer's own canonicalization.
     * The message is first given CRLF line breaks, as an MTA would.
     *
     * @param string $message
     * @param string $publicKey PEM public key.
     *
     * @return bool
     */
    private function dkimVerifies($message, $publicKey)
    {
        $message = preg_replace('/\r?\n/', "\r\n", $message);
        list($header, $body) = explode("\r\n\r\n", $message, 2);

        $fields = [];
        foreach (preg_split('/\r\n(?![ \t])/', $header) as $field) {
            $fields[strtolower(trim(substr($field, 0, strpos($field, ':')), " \t\r\n"))] = $field;
        }
        if (!isset($fields['dkim-signature'])) {
            return false;
        }
        $relaxed = static function ($field) {
            $colon = strpos($field, ':');
            $value = preg_replace('/[ \t]+/', ' ', str_replace("\r\n", '', substr($field, $colon + 1)));

            return strtolower(trim(substr($field, 0, $colon), " \t\r\n")) . ':' . trim($value, " \t\r\n");
        };
        $tags = [];
        foreach (explode(';', substr($fields['dkim-signature'], strpos($fields['dkim-signature'], ':') + 1)) as $tag) {
            if (strpos($tag, '=') !== false) {
                list($name, $value) = explode('=', $tag, 2);
                $tags[trim($name, " \t\r\n")] = preg_replace('/\s+/', '', $value);
            }
        }
        if (
            !isset($tags['a'], $tags['c'], $tags['bh'], $tags['h'], $tags['b'])
            || $tags['a'] !== 'rsa-sha256' || $tags['c'] !== 'relaxed/simple'
        ) {
            return false;
        }

        //Simple body canonicalization: no trailing empty lines, ending in exactly one CRLF
        $canonicalBody = preg_replace('/(\r\n)*$/', '', $body) . "\r\n";
        if ($tags['bh'] !== base64_encode(hash('sha256', $canonicalBody, true))) {
            return false;
        }

        $signed = [];
        foreach (explode(':', $tags['h']) as $name) {
            $name = strtolower(trim($name, " \t\r\n"));
            if (isset($fields[$name])) {
                $signed[] = $relaxed($fields[$name]);
            }
        }
        $signed[] = $relaxed(preg_replace('/(;\s*b=)[^;]*$/', '$1', $fields['dkim-signature']));

        $signature = base64_decode($tags['b']);

        return 1 === openssl_verify(implode("\r\n", $signed), $signature, $publicKey, OPENSSL_ALGO_SHA256);
    }
}
