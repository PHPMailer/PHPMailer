<?php

/**
 * This PHPMailer example shows S/MIME encryption of a message, optionally signed as well.
 *
 * To encrypt a message you need the certificate (public key) of every recipient,
 * typically taken from a signed message they sent you earlier.
 * Only the recipients can decrypt the message, with their private keys.
 *
 * Every recipient, including Cc and Bcc, needs a certificate.
 * If one is missing, invalid, expired, or not usable for encryption,
 * the message is not sent at all: PHPMailer never falls back to sending it unencrypted.
 *
 * Certificates are matched to recipients by the email addresses they contain.
 * To match one explicitly, use the address as the array key.
 *
 * Encryption uses CMS through openssl_cms_encrypt(), so it needs PHP 8.0 or later.
 * RSA and EC (elliptic curve) certificates are both supported.
 *
 * S/MIME encrypts the content and attachments, not the headers:
 * the subject, sender and recipients remain visible.
 */

//Import the PHPMailer class into the global namespace
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../vendor/autoload.php';

//Create a new PHPMailer instance, with exceptions enabled
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host = 'smtp.example.com';
    $mail->Port = 587;
    $mail->SMTPAuth = true;
    $mail->Username = 'from@example.com';
    $mail->Password = 'yourpassword';

    $mail->setFrom('from@example.com', 'First Last');
    $mail->addAddress('whoto@example.com', 'John Doe');
    $mail->addCC('cc@example.com');
    $mail->Subject = 'PHPMailer S/MIME encrypted message';
    $mail->msgHTML(file_get_contents('contents.html'), __DIR__);
    $mail->AltBody = 'This is a plain-text message body';
    $mail->addAttachment('images/phpmailer_mini.png');

    //Optional: sign the message as well. It is signed first, then encrypted.
    $mail->sign(
        '/path/to/cert.crt',
        '/path/to/cert.key',
        'yourSecretPrivateKeyPassword',
        '/path/to/certchain.pem'
    );

    //Configure encryption (the actual encryption does not occur until sending)
    $mail->encrypt([
        //Matched by the email address in the certificate
        '/path/to/whoto.crt',
        //Matched explicitly, here as a PEM string
        'cc@example.com' => file_get_contents('/path/to/cc.crt'),
        //Your own certificate, if you want to be able to read the sent message
        '/path/to/cert.crt',
    ]);
    //The cipher is AES-256-CBC by default; pass an OPENSSL_CIPHER_* constant as a second argument to change it

    //DKIM works as usual, and signs the encrypted message
    //$mail->DKIM_domain = 'example.com';
    //$mail->DKIM_private = '/path/to/dkim_private.pem';
    //$mail->DKIM_selector = 'phpmailer';

    $mail->send();
    echo 'Message sent!';
} catch (Exception $e) {
    //Nothing was sent, encrypted or otherwise
    echo 'Mailer Error: ' . $mail->ErrorInfo;
}
