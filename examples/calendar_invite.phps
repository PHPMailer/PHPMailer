<?php

/**
 * This example shows how to send a meeting invitation that mail clients display with RSVP buttons.
 * The calendar data is generated with spatie/icalendar-generator:
 *
 *     composer require spatie/icalendar-generator
 */

//Import the PHPMailer class into the global namespace
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Spatie\IcalendarGenerator\Components\Calendar;
use Spatie\IcalendarGenerator\Components\Event;
use Spatie\IcalendarGenerator\Enums\ParticipationStatus;
use Spatie\IcalendarGenerator\Properties\TextProperty;

require '../vendor/autoload.php';

$calendar = Calendar::create()
    ->event(
        Event::create('Project review')
            //Keep the same identifier, and increase the sequence, when you send an update
            ->uniqueIdentifier('project-review-2026-12-14@example.com')
            ->startsAt(new DateTimeImmutable('2026-12-14 14:00', new DateTimeZone('Europe/Amsterdam')))
            ->endsAt(new DateTimeImmutable('2026-12-14 15:00', new DateTimeZone('Europe/Amsterdam')))
            //Replies go to the organizer, so send from this address
            ->organizer('organizer@example.com', 'Olivia Organizer')
            ->attendee('alice@example.com', 'Alice Example', ParticipationStatus::NeedsAction, true)
    )
    ->appendProperty(TextProperty::create('METHOD', PHPMailer::ICAL_METHOD_REQUEST));

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host = 'smtp.example.com';
    $mail->SMTPAuth = true;
    $mail->Username = 'organizer@example.com';
    $mail->Password = 'yourpassword';

    $mail->setFrom('organizer@example.com', 'Olivia Organizer');
    $mail->addAddress('alice@example.com', 'Alice Example');
    $mail->Subject = 'Invitation: Project review';
    //The Ical part is only sent alongside an HTML and an alternative body
    $mail->msgHTML('<p>You are invited to the project review on 14 December 2026, 14:00-15:00.</p>');
    $mail->Ical = $calendar->get();

    $mail->send();
    echo 'Invitation sent!';
} catch (Exception $e) {
    echo 'Mailer Error: ' . $mail->ErrorInfo;
}
