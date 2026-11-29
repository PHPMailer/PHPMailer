<?php

/**
 * This example shows how to send a meeting invitation that mail clients display as an invitation,
 * with Accept / Tentative / Decline (RSVP) buttons, instead of as a plain .ics attachment.
 *
 * What clients need to show RSVP buttons:
 * - The iCalendar data in a text/calendar part with a method, alongside the HTML and plain-text bodies.
 *   PHPMailer does this for you when you put the data in the Ical property and the message has an AltBody
 *   (msgHTML() sets one). Don't send the invitation with addStringAttachment() instead: an attachment
 *   with a Content-ID or Content-Disposition is shown as a file in several clients.
 * - METHOD:REQUEST in the calendar data.
 * - An ORGANIZER with a mailto: address. Replies are sent there, so use the address you send from,
 *   and make sure it can receive mail. Clients don't show RSVP buttons to the organizer themselves.
 * - Every recipient as an ATTENDEE with RSVP=TRUE and a mailto: address that matches the address
 *   the message is sent to.
 * - A UID that stays the same for the lifetime of the event, a DTSTAMP, and a SEQUENCE number.
 * - CRLF line breaks, lines folded at 75 octets, and commas, semicolons, backslashes and
 *   line breaks in text values escaped. The helper functions below take care of this.
 *
 * To change the event later, send it again with the same UID, a higher SEQUENCE and a new DTSTAMP.
 * To cancel it, send METHOD:CANCEL with STATUS:CANCELLED, the same UID and a higher SEQUENCE.
 *
 * Gmail may only show invitations from senders that pass SPF and DKIM checks,
 * so send through your domain's own mail server, or sign with DKIM (see DKIM_sign.phps).
 */

//Import the PHPMailer class into the global namespace
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require '../vendor/autoload.php';

/**
 * Escape a text value for iCalendar (RFC 5545 section 3.3.11).
 *
 * @param string $text
 *
 * @return string
 */
function icalText($text)
{
    return str_replace(["\\", ';', ',', "\r\n", "\n"], ["\\\\", '\;', '\,', '\n', '\n'], $text);
}

/**
 * Fold a content line at 75 octets without splitting UTF-8 characters (RFC 5545 section 3.1).
 *
 * @param string $line
 *
 * @return string
 */
function icalFold($line)
{
    $folded = '';
    $limit = 75;
    while (strlen($line) > $limit) {
        $cut = $limit;
        //Don't cut in the middle of a multibyte UTF-8 character
        while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
            --$cut;
        }
        $folded .= substr($line, 0, $cut) . "\r\n ";
        $line = substr($line, $cut);
        //Continuation lines start with a space, which counts towards the 75 octets
        $limit = 74;
    }

    return $folded . $line;
}

/**
 * Build an iCalendar event invitation.
 *
 * @param array $event
 *
 * @return string
 */
function icalInvitation(array $event)
{
    $utc = new DateTimeZone('UTC');
    $format = 'Ymd\THis\Z';
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Example//PHPMailer calendar invite//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:' . $event['method'],
        'BEGIN:VEVENT',
        'UID:' . $event['uid'],
        'SEQUENCE:' . (int) $event['sequence'],
        'DTSTAMP:' . (new DateTime('now', $utc))->format($format),
        'DTSTART:' . (new DateTime($event['start']))->setTimezone($utc)->format($format),
        'DTEND:' . (new DateTime($event['end']))->setTimezone($utc)->format($format),
        'SUMMARY:' . icalText($event['summary']),
        'DESCRIPTION:' . icalText($event['description']),
        'LOCATION:' . icalText($event['location']),
        'STATUS:' . ($event['method'] === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED'),
        'ORGANIZER;CN="' . str_replace('"', '', $event['organizer_name']) . '":mailto:' . $event['organizer_email'],
    ];
    foreach ($event['attendees'] as $email => $name) {
        $lines[] = 'ATTENDEE;CN="' . str_replace('"', '', $name) . '";ROLE=REQ-PARTICIPANT;'
            . 'PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:' . $email;
    }
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    return implode("\r\n", array_map('icalFold', $lines)) . "\r\n";
}

$organizer = ['email' => 'organizer@example.com', 'name' => 'Olivia Organizer'];
$attendees = [
    'alice@example.com' => 'Alice Example',
    'bob@example.com'   => 'Bob Example',
];

$event = [
    'method'          => PHPMailer::ICAL_METHOD_REQUEST,
    //Keep the UID, e.g. in your database, to send updates or a cancellation later
    'uid'             => 'project-review-2026-12-14@example.com',
    //Increase by one for every update or cancellation
    'sequence'        => 0,
    'start'           => '2026-12-14 14:00 Europe/Amsterdam',
    'end'             => '2026-12-14 15:00 Europe/Amsterdam',
    'summary'         => 'Project review',
    'description'     => "Quarterly review of the project.\nPlease bring your figures.",
    'location'        => 'Meeting room 2, Main Street 1, Amsterdam',
    'organizer_email' => $organizer['email'],
    'organizer_name'  => $organizer['name'],
    'attendees'       => $attendees,
];

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host = 'smtp.example.com';
    $mail->Port = 587;
    $mail->SMTPAuth = true;
    $mail->Username = $organizer['email'];
    $mail->Password = 'yourpassword';
    $mail->CharSet = PHPMailer::CHARSET_UTF8;

    //Send from the organizer's address, which receives the replies
    $mail->setFrom($organizer['email'], $organizer['name']);
    foreach ($attendees as $email => $name) {
        $mail->addAddress($email, $name);
    }
    $mail->Subject = 'Invitation: ' . $event['summary'];
    //The HTML and plain-text bodies are shown by clients that don't understand invitations
    $mail->msgHTML(
        '<p>You are invited to <strong>' . htmlspecialchars($event['summary'], ENT_QUOTES, 'UTF-8') . '</strong>'
        . ' on 14 December 2026, 14:00-15:00 (Amsterdam time),'
        . ' in ' . htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8') . '.</p>'
    );
    //The invitation itself; PHPMailer adds it as a text/calendar part with method=REQUEST
    $mail->Ical = icalInvitation($event);

    $mail->send();
    echo 'Invitation sent!';
} catch (Exception $e) {
    echo 'Mailer Error: ' . $mail->ErrorInfo;
}
