<?php

namespace RRZE\RSVP;

use RRZE\RSVP\Mail\EmailLayout;
use RRZE\RSVP\Mail\RoomMessage;
use function RRZE\RSVP\Config\defaultOptions;

defined('ABSPATH') || exit;

class Email
{
    /**
     * Options
     * @var object
     */
    protected $options;

    /**
     * Template object
     * @var object
     */
    protected $template;

    /**
     * True if locale is an english language
     * @var boolean
     */
    protected $isLocaleEnglish;

    protected $settings;

    /**
     * __construct
     */
    public function __construct()
    {
        $this->settings = new Settings(plugin()->getFile());
        $this->options = (object) $this->settings->getOptions();
        $this->template = new Template;
        $this->isLocaleEnglish = Functions::isLocaleEnglish();
    }

    /**
     * doEmail
     * Prepare email data and send email depending on the email context and recipient.
     * @param string $mailContext Which Mail should be sent: 'customerConfirmationRequired', 'customerConfirmed', 'adminConfirmationRequired', 'adminConfirmed', 'newBooking', 'bookingCancelled', 'bookingCheckedIn' or 'bookingCheckedOut'
     * @param string $recipient Who will get the email: 'admin' or 'customer'
     * @param integer $bookingId Booking Id
     * @param string $status Newly persisted booking status. Omit for a notification without a status change.
     * @param string $cancelReason [optional] Reason for cancelling in customer mails: 'notconfirmed' or 'notcheckedin'
     * @param bool $sendPrimary Whether to notify the regular recipient in addition to any configured calendar copy.
     * @return void
     */
    public function doEmail(string $mailContext = '', string $recipient = 'admin', int $bookingId = 0, string $status = '', string $cancelReason = '', bool $sendPrimary = true)
    {
        // Course notifications are emitted by the course service after commit.
        if (Functions::isCourseBooking($bookingId)) {
            return;
        }
        $booking = Functions::getBooking($bookingId);
        if (empty($booking) || $mailContext == '') {
            return;
        }

        $roomMeta = get_post_meta($booking['room']);
        $sendToEmail = isset($roomMeta['rrze-rsvp-room-send-to-email']) ? $roomMeta['rrze-rsvp-room-send-to-email'][0] : '';
        $to = $recipient == 'admin' ? $this->options->email_notification_email : $booking['guest_email'];
        $bookingMode = isset($roomMeta['rrze-rsvp-room-bookingmode']) ? $roomMeta['rrze-rsvp-room-bookingmode'][0] : '';
        $autoConfirmation = isset($roomMeta['rrze-rsvp-room-auto-confirmation']) ? Functions::getBoolValueFromAtt($roomMeta['rrze-rsvp-room-auto-confirmation'][0]) : false;
        // Decide before the templates derive their own display status. Only the transition's
        // first notification owns the calendar copy, never a follow-up such as newBooking.
        $confirmation = $status === 'confirmed' && $recipient === 'customer'
            && ($mailContext === 'adminConfirmed' || ($mailContext === 'customerConfirmed' && $autoConfirmation));
        $cancellation = $status === 'cancelled' && $mailContext === 'bookingCancelled';
        $sendCopy = ($confirmation || $cancellation) && $booking['status'] === $status
            && is_email($sendToEmail) && in_array($bookingMode, ['reservation', 'consultation', 'no-check'], true);
        if (!$sendPrimary && !$sendCopy) {
            return;
        }
        $adminConfirmationRequired = $autoConfirmation ? false : true; // Verwirrende Post-Meta-Bezeichnung vereinfacht
        $showConfirmationButton = false;
        $showCheckinButton = false;
        $showCheckoutButton = false;
        $showCancelButton = false;
        $showNotes = false;
        $cancelReason_en = false;
        if ($cancelReason == '') {
            $cancelReason = false;
            $cancelReason_en = false;
        }

        // TODO: neues internes Bemerkungsfeld
        switch ($mailContext) {
            case 'customerConfirmationRequired':
                $subject = $this->options->email_force_to_confirm_subject;
                $subject_en = $this->options->email_force_to_confirm_subject_en;
                $text = $this->options->email_force_to_confirm_text;
                $text_en = $this->options->email_force_to_confirm_text_en;
                $showConfirmationButton = true;
                $showCancelButton = true;
                $showNotes = true;
                break;
            case 'customerConfirmed':
                if ($adminConfirmationRequired) {
                    if ($recipient == 'admin') {
                        $subject = _x('[RSVP] Confirm new booking', 'Mail Subject for room admin: new booking received', 'rrze-rsvp');
                        $subject_en = '[RSVP] Confirm new booking';
                        $text = __('You received a new request for a booking.', 'rrze-rsvp');
                        $text_en = 'You received a new request for a booking.';
                        $showConfirmationButton = true;
                        $showCancelButton = true;
                        $showNotes = true;
                    } elseif ($recipient == 'customer') {
                        $subject = $this->options->email_received_subject;
                        $subject_en = $this->options->email_received_subject_en;
                        $text = $this->options->email_received_text;
                        $text_en = $this->options->email_received_text_en;
                        $showCancelButton = true;
                    }
                } else {
                    $subject = $this->options->email_confirm_subject;
                    $subject_en = $this->options->email_confirm_subject_en;
                    $text = $this->options->email_confirm_text;
                    $text_en = $this->options->email_confirm_text_en;
                    $showCheckinButton = true;
                    $showCheckoutButton = true;
                    $showCancelButton = true;
                    $status = 'confirmed';
                    $showNotes = true;
                }
                break;
            case 'adminConfirmationRequired':
                if ($recipient == 'admin') {
                    $subject = _x('[RSVP] Confirm new booking', 'Mail Subject for room admin: new booking received', 'rrze-rsvp');
                    $subject_en = '[RSVP] Confirm new booking';
                    $text = __('You received a new request for a booking.', 'rrze-rsvp');
                    $text_en = 'You received a new request for a booking.';
                    $showConfirmationButton = true;
                    $showCancelButton = true;
                    $showNotes = true;
                } elseif ($recipient == 'customer') {
                    $subject = $this->options->email_received_subject;;
                    $subject_en = $this->options->email_received_subject_en;
                    $text = $this->options->email_received_text;
                    $text_en = $this->options->email_received_text_en;
                    $showCancelButton = true;
                }
                break;
            case 'adminConfirmed':
                $subject = $this->options->email_confirm_subject;
                $subject_en = $this->options->email_confirm_subject_en;
                $text = $this->options->email_confirm_text;
                $text_en = $this->options->email_confirm_text_en;
                $showCheckinButton = true;
                $showCheckoutButton = true;
                $showCancelButton = true;
                $showNotes = true;
                $status = 'confirmed';
                break;
            case 'newBooking':
                $subject = _x('[RSVP] New booking', 'Mail Subject for room admin: new booking received', 'rrze-rsvp');
                $subject_en = '[RSVP] New booking';
                $text = __('You received a new booking.', 'rrze-rsvp');
                $text_en = 'You received a new booking.';
                $showNotes = true;
                break;
            case 'bookingCancelled':
                if ($recipient == 'admin') {
                    $subject = __('[RSVP] Booking cancelled', 'rrze-rsvp');
                    $subject_en = '[RSVP] Booking cancelled';
                    $text = __('A booking has been cancelled by the customer.', 'rrze-rsvp');
                    $text_en = 'A booking has been cancelled by the customer.';
                } elseif ($recipient == 'customer') {
                    $subject = $this->options->email_cancel_subject;
                    $subject_en = $this->options->email_cancel_subject_en;
                    $text = $this->options->email_cancel_text;
                    $text_en = $this->options->email_cancel_text_en;
                    if ($cancelReason == 'notconfirmed') {
                        $cancelReason = $this->options->email_cancel_reason_notconfirmed;
                        $cancelReason_en = $this->options->email_cancel_reason_notconfirmed_en;
                    } elseif ($cancelReason == 'notcheckedin') {
                        $cancelReason = $this->options->email_cancel_reason_notcheckedin;
                        $cancelReason_en = $this->options->email_cancel_reason_notcheckedin_en;
                    }
                }
                break;
            case 'bookingCheckedIn':
                $subject = $this->options->email_confirm_subject;
                $subject_en = $this->options->email_confirm_subject_en;
                $text = $this->options->email_confirm_text;
                $text_en = $this->options->email_confirm_text_en;
                $showCheckinButton = false;
                $showCheckoutButton = true;
                $showCancelButton = false;
                $status = 'checked-in';
                break;
            case 'bookingCheckedOut':
                $subject = __('Seat checked out', 'rrze-rsvp');
                $subject_en = 'Seat checked out';
                $text = __('A customer has checked out from a seat:', 'rrze-rsvp');
                $text_en = 'A customer has checked out from a seat:';
                break;
            default:
                break;
        }

        if ($bookingMode == 'no-check' || $bookingMode == 'consultation') {
            $showCheckinButton = false;
            $showCheckoutButton = false;
        }

        $subject = EmailLayout::plainText($this->placeholderParser($subject, $booking, true));
        $subject_en = EmailLayout::plainText($this->placeholderParser($subject_en, $booking, true));
        $htmlText = wp_kses_post($this->placeholderParser($text, $booking, true));
        $htmlText_en = wp_kses_post($this->placeholderParser($text_en, $booking, true));

        $data = [];

        // Misc mail infos
        $data['is_locale_not_english'] = !$this->isLocaleEnglish ? true : false;

        if ($bookingMode == 'consultation') {
            $data['to_admin'] = true;
        } else {
            $data['to_admin'] = $recipient == 'admin' ? true : false;
        }

        $booking['booking_mode'] = $bookingMode;

        $data['instant_checkin'] = false;
        $data['checked_in'] = ($status == 'checked-in');

        // Website data
        $data['site_url'] = site_url();
        $data['site_name'] = get_bloginfo('name') ? get_bloginfo('name') : parse_url(site_url(), PHP_URL_HOST);

        // Booking data
        $data['subject'] = $subject;
        $data['subject_en'] = $subject_en;
        $data['text_html'] = $htmlText;
        $data['text_en_html'] = $htmlText_en;
        $data['text'] = EmailLayout::plainText($htmlText);
        $data['text_en'] = EmailLayout::plainText($htmlText_en);
        $data['reason'] = EmailLayout::plainText((string) $cancelReason);
        $data['reason_en'] = EmailLayout::plainText((string) $cancelReason_en);
        $data['mail_status'] = match ($mailContext) {
            'bookingCancelled' => 'cancelled',
            'bookingCheckedIn' => 'checked-in',
            'bookingCheckedOut' => 'checked-out',
            'customerConfirmationRequired' => 'booked',
            'adminConfirmationRequired' => 'customer-confirmed',
            'customerConfirmed' => $adminConfirmationRequired ? 'customer-confirmed' : 'confirmed',
            'adminConfirmed' => 'confirmed',
            default => $status ?: ($booking['status'] ?? ''),
        };
        $data['date'] = $booking['date'];
        $data['date_en'] = $booking['date_en'];
        $data['time'] = $booking['time'];
        $data['time_en'] = $booking['time_en'];
        $data['room_name'] = $booking['room_name'];
        $data['location'] = trim(($booking['room_street'] ?? '') . "\n"
            . trim(($booking['room_zip'] ?? '') . ' ' . ($booking['room_city'] ?? '')));
        $data['seat_name'] = ($bookingMode != 'consultation') ? $booking['seat_name'] : '';
        $data['customer']['name'] = sprintf('%s: %s %s', __('Name', 'rrze-rsvp'), $booking['guest_firstname'], $booking['guest_lastname']);
        $data['customer']['email'] = sprintf('%s: %s', __('Email', 'rrze-rsvp'), $booking['guest_email']);
        $data['customer_name'] = trim($booking['guest_firstname'] . ' ' . $booking['guest_lastname']);
        $data['customer_email'] = $booking['guest_email'];
        $data['notes'] = $booking['notes'];

        // Show Booking Notes
        if (
            isset($roomMeta['rrze-rsvp-room-notes-check'])
            && $roomMeta['rrze-rsvp-room-notes-check'][0] == 'on'
            && $showNotes === true
            && $booking['notes'] != ''
        ) {
            $defaults = defaultOptions();
            $notesLabel = $roomMeta['rrze-rsvp-room-notes-label'][0];
            if ($notesLabel == '') {
                $notesLabel = $defaults['room-notes-label'];
            }
            $data['show_notes'] = true;
            $data['notes_label'] = $notesLabel;
            $data['customer']['notes'] = $notesLabel . ":\n" . $booking['notes'];
        } else {
            $data['show_notes'] = false;
        }

        // Confirmation Button
        if ($showConfirmationButton) {
            $data['show_confirm_button'] = true;
            if ($recipient == 'admin') {
                $data['confirm_url'] = Functions::bookingReplyUrl('confirm', sprintf('%s-%s', $bookingId, $booking['start']), $bookingId);
                $data['confirm_text'] = __("Please confirm the customer's booking.", 'rrze-rsvp');
                $data['confirm_text_en'] = "Please confirm the customer's booking.";
                $data['alt_confirm_text'] = __("Please confirm the customer's booking.", 'rrze-rsvp');
                $data['alt_confirm_text_en'] = "Please confirm the customer's booking.";
            } else {
                $data['confirm_url'] = Functions::bookingReplyUrl('confirm', sprintf('%s-%s-customer', $bookingId, $booking['start']), $bookingId);
                $data['confirm_text'] = __('Please confirm your booking now.', 'rrze-rsvp');
                $data['confirm_text_en'] = 'Please confirm your booking now.';
                $data['alt_confirm_text'] = __('Please confirm your booking now.', 'rrze-rsvp');
                $data['alt_confirm_text_en'] = 'Please confirm your booking now.';
            }
            $data['confirm_btn'] = _x('Confirm', 'Booking', 'rrze-rsvp');
            $data['confirm_btn_en'] = 'Confirm';
        } else {
            $data['show_confirm_button'] = false;
        }

        // Cancel Button
        if ($showCancelButton) {
            $data['show_cancel_btn'] = true;
            if ($recipient == 'admin') {
                $data['cancel_url'] = Functions::bookingReplyUrl('cancel', sprintf('%s-%s', $bookingId, $booking['start']), $bookingId);
                $data['cancel_text'] = '';
                $data['cancel_text_en'] = '';
                $data['alt_cancel_text'] = '';
                $data['alt_cancel_text_en'] = '';
            } else {
                $data['cancel_url'] = Functions::bookingReplyUrl('cancel', sprintf('%s-%s-customer', $bookingId, $booking['start']), $bookingId);
                $data['cancel_text'] = __('Please cancel your booking in time if your plans change.', 'rrze-rsvp');
                $data['cancel_text_en'] = 'Please cancel your booking in time if your plans change.';
                $data['alt_cancel_text'] = __('Please cancel your booking in time if your plans change.', 'rrze-rsvp');
                $data['alt_cancel_text_en'] = 'Please cancel your booking in time if your plans change.';
            }
            $data['cancel_btn'] = _x('Cancel', 'Booking', 'rrze-rsvp');
            $data['cancel_btn_en'] = 'Cancel';
        } else {
            $data['show_cancel_btn'] = false;
        }

        // CheckIn Button
        if ($showCheckinButton) {
            $data['show_checkin_btn'] = true;
            $data['checkin_url'] = Functions::bookingReplyUrl('checkin', sprintf('%s-%s-customer', $bookingId, $booking['start']), $bookingId);
            $data['checkin_btn'] = __('Check In', 'rrze-rsvp');
            $data['checkin_btn_en'] = 'Check In';
            $forceCheckin = isset($roomMeta['rrze-rsvp-room-force-to-checkin']) ? $roomMeta['rrze-rsvp-room-force-to-checkin'][0] : '';

            if ($forceCheckin) {
                $checkInTime = isset($roomMeta['rrze-rsvp-room-check-in-time']) ? $roomMeta['rrze-rsvp-room-check-in-time'][0] : '';
                if ($checkInTime == '') {
                    $defaultCheckInTime = $this->settings->getDefault('general', 'check-in-time');
                    $settingsCheckInTime = $this->settings->getOption('general', 'check-in-time', $defaultCheckInTime, true);
                    $checkInTime = $settingsCheckInTime;
                }
                $bookingTimeStamp = $booking['booking_date_timestamp'];
                $bookingStart = $booking['start'];
                if ($bookingStart < $bookingTimeStamp) {
                    //Seat booked after beginning of timeslot
                    $timeStampCheckIn = $bookingTimeStamp + ($checkInTime * MINUTE_IN_SECONDS);
                } else {
                    $timeStampCheckIn = $bookingStart + ($checkInTime * MINUTE_IN_SECONDS);
                }
                $checkInLimit = Functions::timeFormat($timeStampCheckIn);
                $checkInLimit_en = date('g:i a', $timeStampCheckIn);
                $data['checkin_text'] = sprintf(__('Please check-in your booking on site until %s.', 'rrze-rsvp'), $checkInLimit);
                $data['checkin_text_en'] = sprintf('Please check-in your booking on site until %s.', $checkInLimit_en);
                $data['alt_checkin_text'] = sprintf(__('Please check-in your booking on site until %s.', 'rrze-rsvp'), $checkInLimit);
                $data['alt_checkin_text_en'] = sprintf('Please check-in your booking on site until %s.', $checkInLimit_en);
            } else {
                $data['checkin_text'] = __('Please check-in your booking on site.', 'rrze-rsvp');
                $data['checkin_text_en'] = 'Please check-in your booking on site.';
                $data['alt_checkin_text'] = __('Please check-in your booking on site.', 'rrze-rsvp');
                $data['alt_checkin_text_en'] = 'Please check-in your booking on site.';
            }
        } else {
            $data['show_checkin_btn'] = false;
        }

        // CheckOut Button
        if ($showCheckoutButton) {
            $data['show_checkout_btn'] = true;
            $data['checkout_url'] = Functions::bookingReplyUrl('checkout', sprintf('%s-%s-customer', $bookingId, $booking['start']), $bookingId);
            $data['checkout_btn'] = __('Check Out', 'rrze-rsvp');
            $data['checkout_btn_en'] = 'Check Out';
            $data['checkout_text'] = __('Please check out when you leave the site.', 'rrze-rsvp');
            $data['checkout_text_en'] = 'Please check out when you leave the site.';
            $data['alt_checkout_text'] = __('Please check out when you leave the site.', 'rrze-rsvp');
            $data['alt_checkout_text_en'] = 'Please check out when you leave the site.';
        } else {
            $data['show_checkout_btn'] = false;
        }

        if ($showCheckinButton || $showCheckoutButton) {
            $data['show_check_btns'] = true;
        } else {
            $data['show_check_btns'] = false;
        }

        if ($sendPrimary) {
            $attachment = '';
            if ($status == 'confirmed' || $mailContext == 'newBooking' || $status == 'cancelled' || $mailContext == 'bookingCancelled') {
                $icsFilename = sprintf('%s-%s.ics', sanitize_title($booking['room_name']), date('YmdHi', $booking['start']));
                $icsContent = ICS::generate($booking, $icsFilename);
                $attachment = $this->tempFile($icsFilename, $icsContent);
            }

            $message = RoomMessage::render($data);
            $altMessage = $this->renderPlainMessage($data);
            $this->send($to, $subject, $message, $altMessage, $attachment);
        }

        // Send ICS to separate address if requested
        if ($sendCopy) {
            if ($confirmation) {
                $subject = __('New confirmed booking', 'rrze-rsvp');
                $subject_en = 'New confirmed booking';
                $text = __('There is a new confirmed booking for your room. Calendar file (.ics) attached.', 'rrze-rsvp');
                $text_en = 'There is a new confirmed booking for your room. Calendar file (.ics) attached.';
            } else {
                $subject = __('Booking has been cancelled', 'rrze-rsvp');
                $subject_en = 'Booking has been cancelled';
                if ($recipient === 'admin') {
                    $text = __('A booking for your room has been cancelled by the customer. Calendar file (.ics) attached.', 'rrze-rsvp');
                    $text_en = 'A booking for your room has been cancelled by the customer. Calendar file (.ics) attached.';
                } elseif ($cancelReason !== false) {
                    $text = $subject;
                    $text_en = $subject_en;
                } else {
                    $text = __('A booking for your room has been cancelled by the administrator. Calendar file (.ics) attached.', 'rrze-rsvp');
                    $text_en = 'A booking for your room has been cancelled by the administrator. Calendar file (.ics) attached.';
                }
            }
            $customerName = sprintf('%s: %s %s', __('Name', 'rrze-rsvp'), $booking['guest_firstname'], $booking['guest_lastname']);
            $customerEmail = sprintf('%s: %s', __('Email', 'rrze-rsvp'), $booking['guest_email']);

            $data['subject'] = $subject;
            $data['subject_en'] = $subject_en;
            $data['text'] = $text;
            $data['text_en'] = $text_en;
            $data['text_html'] = esc_html($text);
            $data['text_en_html'] = esc_html($text_en);
            $data['mail_status'] = $status;
            $data['customer']['name'] = $customerName;
            $data['customer']['email'] = $customerEmail;
            $data['show_check_btns'] = false;
            $data['show_cancel_btn'] = false;
            $data['show_confirm_button'] = false;
            $data['show_checkin_btn'] = false;
            $data['show_checkout_btn'] = false;
            if (
                isset($roomMeta['rrze-rsvp-room-notes-check'])
                && $roomMeta['rrze-rsvp-room-notes-check'][0] == 'on'
                && $showNotes === true
                && $booking['notes'] != ''
            ) {
                $defaults = defaultOptions();
                $notesLabel = $roomMeta['rrze-rsvp-room-notes-label'][0];
                if ($notesLabel == '') {
                    $notesLabel = $defaults['room-notes-label'];
                }
                $data['show_notes'] = true;
                $data['notes_label'] = $notesLabel;
                $data['customer']['notes'] = $notesLabel . ":\n" . $booking['notes'];
            } else {
                $data['show_notes'] = false;
            }

            $message = RoomMessage::render($data);
            $altMessage = $this->renderPlainMessage($data);

            $icsFilename = sprintf('%s-%s-copy.ics', sanitize_title($booking['room_name']), date('YmdHi', $booking['start']));
            $icsContent = ICS::generate($booking, $icsFilename, 'send-to-email');
            $attachment = $this->tempFile($icsFilename, $icsContent);

            $this->send($sendToEmail, $subject, $message, $altMessage, $attachment);
        }
    }

    /**
     * Preserve the existing plain-text template and restore literal braces protected by Parser.
     * @param array $data Prepared room-mail values, with rich text already converted to plain text.
     * @return string Readable alternative without parser escape characters.
     */
    protected function renderPlainMessage(array $data): string
    {
        return str_replace("{\f{", '{{', $this->template->getContent('email/email.txt', $data));
    }

    /**
     * send
     * Send an email.
     * @param string $to
     * @param string $subject
     * @param string $message
     * @param string $altMessage
     * @param string $attachment
     * @return bool Whether WordPress accepted the message for delivery.
     */
    public function send(string $to, string $subject, string $message, string $altMessage = '', string $attachment = ''): bool
    {
        $body = $message;
        $altBody = $altMessage;

        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit'
        ];

        /**
         * Set the plain-text alternative for this message only.
         *
         * @param object $phpmailer WordPress mailer instance.
         * @return void
         */
        $setAltBody = static function ($phpmailer) use ($altBody): void {
            $phpmailer->AltBody = $altBody;
        };
        add_action('phpmailer_init', $setAltBody);

        add_filter('wp_mail_from', [$this, 'filterEmail']);
        add_filter('wp_mail_from_name', [$this, 'filterName']);

        try {
            return (bool) wp_mail($to, $subject, $body, $headers, $attachment);
        } finally {
            remove_action('phpmailer_init', $setAltBody);
            remove_filter('wp_mail_from_name', [$this, 'filterName']);
            remove_filter('wp_mail_from', [$this, 'filterEmail']);
        }
    }

    /**
     * placeholderParser
     * YA Email Template Parser.
     * @param string $text
     * @param array $booking Booking data
     * @param bool $html Escape dynamic values while preserving configured template formatting.
     * @return string
     */
    protected function placeholderParser(string $text, array $booking, bool $html = false): string
    {
        $data = [
            'date' => $booking['date'],
            'time' => $booking['time'],
            'date_en' => $booking['date_en'],
            'time_en' => $booking['time_en'],
            'room_name' => $booking['room_name'],
            'seat_name' => $booking['seat_name'],
            'guest_name' => $booking['guest_firstname'] . ' ' . $booking['guest_lastname'],
            'guest_email' => $booking['guest_email'],
            'notes' => $booking['notes'],
        ];

        // One pass prevents placeholder-like participant text from being interpreted again.
        return preg_replace_callback('/\{\{([^{}]+)\}\}/',
            /**
             * @param array $match Template placeholder.
             * @return string Context-escaped substitution.
             */
            static function (array $match) use ($data, $html): string {
                $value = (string) ($data[$match[1]] ?? '');
                return $html ? esc_html($value) : $value;
            }, $text);
    }

    /**
     * tempFile
     * Create temporary file in system temporary directory.
     * @param string $name File name
     * @param string $content File content
     * @return string File path
     */
    protected function tempFile(string $name, string $content)
    {
        $file = DIRECTORY_SEPARATOR
            . trim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . ltrim($name, DIRECTORY_SEPARATOR);
        file_put_contents($file, $content);
        register_shutdown_function(function () use ($file) {
            @unlink($file);
        });
        return $file;
    }

    /**
     * filterEmail
     * Callable function of the hook 'wp_mail_from'.
     * Filters the email address to send from.
     * @param string $from Sender's email address
     * @return string
     */
    public function filterEmail($from): string
    {
        $newFrom = $this->options->email_sender_email;
        return ($newFrom != '') ? $newFrom : $from;
    }

    /**
     * filterName
     * Callable function of the hook 'wp_mail_from_name'.
     * Filters the name to associate with the "from" email address.
     * @param string $name Sender's name
     * @return string
     */
    public function filterName($name): string
    {
        $newName = $this->options->email_sender_name;
        return ($newName != '') ? $newName : $name;
    }
}
