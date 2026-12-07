<?php

/**
 * PHPMailer::parseAddresses() is deprecated and will be removed in PHPMailer 8.0.
 * This example shows a replacement using zbateson/mail-mime-parser,
 * a complete MIME parser (also used by imapengine). It requires PHP 8.1 or later.
 * Install it with `composer require zbateson/mail-mime-parser`.
 *
 * One known limit: an IPv6 address literal is only parsed inside angle brackets,
 * so write `<user@[IPv6:2001:db8::1]>` rather than `user@[IPv6:2001:db8::1]`.
 */

//Import PHPMailer classes into the global namespace
use PHPMailer\PHPMailer\PHPMailer;
use ZBateson\MailMimeParser\Header\AddressHeader;

//Load dependencies from composer
//If this causes an error, run 'composer install'
require '../vendor/autoload.php';

/**
 * Parse an address list into the same format as PHPMailer::parseAddresses().
 *
 * @param string $addrstr The address list string, e.g. the value of a To header
 *
 * @return array<array{name: string, address: string}>
 */
function parseAddresses($addrstr)
{
    $addresses = [];
    $header = new AddressHeader('To', $addrstr);
    //Addresses inside groups are included
    foreach ($header->getAddresses() as $address) {
        if (PHPMailer::validateAddress($address->getEmail())) {
            $addresses[] = ['name' => $address->getName(), 'address' => $address->getEmail()];
        }
    }

    return $addresses;
}

print_r(parseAddresses('"Doe, John" <john@example.com>, Friends: =?UTF-8?Q?J=C3=B6rg?= <jorg@example.com>;'));
