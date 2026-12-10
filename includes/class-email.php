<?php
/**
 * E-Mail-System für Sodala Stay Manager:
 * - Verwaltung zweisprachiger E-Mail-Vorlagen (Website-Sprache/Englisch)
 * - Ereignisbasierte Benachrichtigungen (Gast & Admin)
 * - HTML- & Text-E-Mails mit Platzhaltern und Textbausteinen
 * - Automatische Gastsprachen-Erkennung (Hauptsprachen-Länder -> Website-Sprache,
 *   alle anderen -> Englisch; siehe Sodastma_I18n::base_locale())
 * - Vorlagenvalidierung, Platzhalter-Ersetzung & Live-Vorschau
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Email {

	const TYPE_GUEST_NEW_RESERVATION = 'guest_new_reservation';
	const TYPE_ADMIN_NEW_RESERVATION = 'admin_new_reservation';
	const TYPE_GUEST_APPROVAL        = 'guest_approval';
	const TYPE_GUEST_REJECTION       = 'guest_rejection';
	const TYPE_GUEST_BOOKING_CHANGED = 'guest_booking_changed';
	const TYPE_GUEST_DASHBOARD_MSG   = 'guest_dashboard_message';
	const TYPE_GUEST_INVOICE         = 'guest_invoice';
	const TYPE_GUEST_PAYMENT_RECEIVED = 'guest_payment_received';

	/**
	 * Flag zur Unterdrückung der automatischen Hook-E-Mail bei Statuswechsel,
	 * wenn der Admin explizit eine alternative Vorlage oder 'none' gewählt hat.
	 *
	 * @var bool
	 */
	public static $suppress_status_email = false;

	/**
	 * Initialisiert Aktionen und Filter.
	 */
	public static function init() {
		add_action( 'sodastma_reservation_created', array( __CLASS__, 'on_reservation_created' ), 10, 2 );
		add_action( 'sodastma_reservation_status_changed', array( __CLASS__, 'on_reservation_status_changed' ), 10, 3 );
	}

	/**
	 * Prüft, ob E-Mail-Benachrichtigungen global aktiviert sind.
	 *
	 * @return bool True wenn Benachrichtigungen aktiv sind.
	 */
	public static function is_notifications_enabled(): bool {
		return '1' === (string) get_option( 'sodastma_email_notifications_enabled', '1' );
	}

	/**
	 * Liste aller festen System-E-Mail-Typen.
	 *
	 * @return array
	 */
	public static function get_system_types() {
		$types = array(
			self::TYPE_GUEST_NEW_RESERVATION => array(
				'id'              => self::TYPE_GUEST_NEW_RESERVATION,
				'name'            => __( 'E-Mail an Gast nach neuer Reservierung', 'sodala-stay-manager' ),
				'recipient'       => 'guest',
				'recipient_label' => __( 'Gast', 'sodala-stay-manager' ),
				'description'     => __( 'Wird automatisch an den Gast gesendet, sobald eine Buchungsanfrage eingeht.', 'sodala-stay-manager' ),
				'is_system'       => true,
				'can_delete'      => false,
			),
			self::TYPE_ADMIN_NEW_RESERVATION => array(
				'id'              => self::TYPE_ADMIN_NEW_RESERVATION,
				'name'            => __( 'E-Mail an Admin nach neuer Reservierung', 'sodala-stay-manager' ),
				'recipient'       => 'admin',
				'recipient_label' => __( 'Admin', 'sodala-stay-manager' ),
				'description'     => __( 'Informiert den Administrator per E-Mail über eine neue Buchungsanfrage.', 'sodala-stay-manager' ),
				'is_system'       => true,
				'can_delete'      => false,
			),
			self::TYPE_GUEST_APPROVAL        => array(
				'id'              => self::TYPE_GUEST_APPROVAL,
				'name'            => __( 'E-Mail an Gast nach Bestätigung (Annehmen)', 'sodala-stay-manager' ),
				'recipient'       => 'guest',
				'recipient_label' => __( 'Gast', 'sodala-stay-manager' ),
				'description'     => __( 'Wird an den Gast gesendet, wenn der Status der Buchung auf "Angenommen" gesetzt wird.', 'sodala-stay-manager' ),
				'is_system'       => true,
				'can_delete'      => false,
			),
			self::TYPE_GUEST_REJECTION       => array(
				'id'              => self::TYPE_GUEST_REJECTION,
				'name'            => __( 'E-Mail an Gast nach Ablehnung', 'sodala-stay-manager' ),
				'recipient'       => 'guest',
				'recipient_label' => __( 'Gast', 'sodala-stay-manager' ),
				'description'     => __( 'Wird an den Gast gesendet, wenn die Buchung abgelehnt wird.', 'sodala-stay-manager' ),
				'is_system'       => true,
				'can_delete'      => false,
			),
			self::TYPE_GUEST_BOOKING_CHANGED => array(
				'id'              => self::TYPE_GUEST_BOOKING_CHANGED,
				'name'            => __( 'E-Mail an Gast nach Bearbeitung durch Admin', 'sodala-stay-manager' ),
				'recipient'       => 'guest',
				'recipient_label' => __( 'Gast', 'sodala-stay-manager' ),
				'description'     => __( 'Wird an den Gast gesendet, wenn Buchungsdetails (Termin, Personen etc.) geändert wurden.', 'sodala-stay-manager' ),
				'is_system'       => true,
				'can_delete'      => false,
			),
			self::TYPE_GUEST_DASHBOARD_MSG   => array(
				'id'              => self::TYPE_GUEST_DASHBOARD_MSG,
				'name'            => __( 'E-Mail an Gast aus dem Dashboard (manuell)', 'sodala-stay-manager' ),
				'recipient'       => 'guest',
				'recipient_label' => __( 'Gast', 'sodala-stay-manager' ),
				'description'     => __( 'Vorlage für individuelle Nachrichten, die der Admin aus dem Reservierungs-Cockpit an den Gast sendet.', 'sodala-stay-manager' ),
				'is_system'       => true,
				'can_delete'      => false,
			),
			self::TYPE_GUEST_PAYMENT_RECEIVED => array(
				'id'              => self::TYPE_GUEST_PAYMENT_RECEIVED,
				'name'            => __( 'E-Mail an Gast: Zahlungsbestätigung', 'sodala-stay-manager' ),
				'recipient'       => 'guest',
				'recipient_label' => __( 'Gast', 'sodala-stay-manager' ),
				'description'     => __( 'Wird optional gesendet, wenn im Reservierungs-Cockpit eine Zahlung (Anzahlung/Restzahlung) erfasst wird.', 'sodala-stay-manager' ),
				'is_system'       => true,
				'can_delete'      => false,
			),
		);

		return apply_filters( 'sodastma_email_system_types', $types );
	}

	/**
	 * Liste benutzerdefinierter Vorlagentypen.
	 *
	 * @return array
	 */
	public static function get_custom_types() {
		$custom = get_option( 'sodastma_email_custom_types', array() );
		if ( ! is_array( $custom ) ) {
			return array();
		}
		return apply_filters( 'sodastma_email_custom_types', $custom );
	}

	/**
	 * Liste aller Typen (System + Custom).
	 *
	 * @return array
	 */
	public static function get_types() {
		$types  = self::get_system_types();
		$custom = self::get_custom_types();
		foreach ( $custom as $k => $c ) {
			$types[ $k ] = $c;
		}
		return $types;
	}

	/**
	 * Mögliche Kategorien/Einsatzzwecke für alternative Vorlagen.
	 *
	 * @return array
	 */
	public static function get_action_categories() {
		$categories = array(
			self::TYPE_GUEST_APPROVAL        => array(
				'id'          => self::TYPE_GUEST_APPROVAL,
				'label'       => __( 'Bestätigung (Annehmen)', 'sodala-stay-manager' ),
				'default_tpl' => self::TYPE_GUEST_APPROVAL,
			),
			self::TYPE_GUEST_REJECTION       => array(
				'id'          => self::TYPE_GUEST_REJECTION,
				'label'       => __( 'Ablehnung', 'sodala-stay-manager' ),
				'default_tpl' => self::TYPE_GUEST_REJECTION,
			),
			self::TYPE_GUEST_BOOKING_CHANGED => array(
				'id'          => self::TYPE_GUEST_BOOKING_CHANGED,
				'label'       => __( 'Bearbeitung durch Admin', 'sodala-stay-manager' ),
				'default_tpl' => self::TYPE_GUEST_BOOKING_CHANGED,
			),
			self::TYPE_GUEST_DASHBOARD_MSG   => array(
				'id'          => self::TYPE_GUEST_DASHBOARD_MSG,
				'label'       => __( 'Freie Nachricht aus dem Dashboard', 'sodala-stay-manager' ),
				'default_tpl' => self::TYPE_GUEST_DASHBOARD_MSG,
			),
			self::TYPE_GUEST_PAYMENT_RECEIVED => array(
				'id'          => self::TYPE_GUEST_PAYMENT_RECEIVED,
				'label'       => __( 'Zahlungsbestätigung', 'sodala-stay-manager' ),
				'default_tpl' => self::TYPE_GUEST_PAYMENT_RECEIVED,
			),
			'general'                        => array(
				'id'          => 'general',
				'label'       => __( 'Allgemein (für alle Aktionen verfügbar)', 'sodala-stay-manager' ),
				'default_tpl' => self::TYPE_GUEST_DASHBOARD_MSG,
			),
		);

		return apply_filters( 'sodastma_email_action_categories', $categories );
	}

	/**
	 * Liefert alle Vorlagen, die für eine bestimmte Aktion als Option infrage kommen.
	 *
	 * @param string $action_category z.B. guest_approval, guest_rejection, guest_booking_changed, guest_invoice, guest_dashboard_message
	 * @return array
	 */
	public static function get_templates_for_action( $action_category ) {
		$types   = self::get_types();
		$matches = array();

		// Standard-Systemvorlage
		if ( isset( $types[ $action_category ] ) ) {
			$matches[ $action_category ] = $types[ $action_category ];
			$matches[ $action_category ]['is_default'] = true;
		}

		// Benutzerdefinierte Vorlagen für diese Kategorie oder allgemein
		$custom = self::get_custom_types();
		foreach ( $custom as $cid => $cinfo ) {
			$cat = $cinfo['category'] ?? 'general';
			if ( $cat === $action_category || 'general' === $cat ) {
				$matches[ $cid ] = $cinfo;
				$matches[ $cid ]['is_default'] = false;
			}
		}

		return $matches;
	}

	/**
	 * Legt eine neue benutzerdefinierte Vorlage an.
	 *
	 * @param string $name Name der Vorlage (z.B. "Bestätigung ohne Anzahlung")
	 * @param string $category Kategorie / Einsatzzweck
	 * @param string $clone_from Vorlage, aus der der Inhalt kopiert werden soll
	 * @return string|false ID der neuen Vorlage oder false
	 */
	public static function create_custom_type( $name, $category = 'general', $clone_from = '' ) {
		$name = sanitize_text_field( trim( (string) $name ) );
		if ( empty( $name ) ) {
			return false;
		}

		$categories = self::get_action_categories();
		if ( ! isset( $categories[ $category ] ) ) {
			$category = 'general';
		}

		$id = 'tpl_custom_' . substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 8 );

		$cat_label    = $categories[ $category ]['label'];
		$custom_types = self::get_custom_types();

		$custom_types[ $id ] = array(
			'id'              => $id,
			'name'            => $name,
			'category'        => $category,
			'category_label'  => $cat_label,
			'recipient'       => 'guest',
			'recipient_label' => __( 'Gast', 'sodala-stay-manager' ),
			'description'     => sprintf(
				/* translators: %s: Name der Kategorie */
				__( 'Alternative Vorlage für: %s', 'sodala-stay-manager' ),
				$cat_label
			),
			'is_custom'       => true,
			'can_delete'      => true,
			'created_at'      => time(),
		);

		update_option( 'sodastma_email_custom_types', $custom_types );

		// Ausgangs-Vorlage kopieren
		$source_tpl = array();
		if ( ! empty( $clone_from ) ) {
			$source_tpl = self::get_template( $clone_from );
		} elseif ( ! empty( $categories[ $category ]['default_tpl'] ) ) {
			$source_tpl = self::get_template( $categories[ $category ]['default_tpl'] );
		}

		$all_templates = get_option( 'sodastma_email_templates', array() );
		if ( ! is_array( $all_templates ) ) {
			$all_templates = array();
		}

		$all_templates[ $id ] = array(
			'enabled'    => 1,
			'is_html'    => isset( $source_tpl['is_html'] ) ? (int) $source_tpl['is_html'] : 1,
			'subject'    => isset( $source_tpl['subject'] ) ? $source_tpl['subject'] : $name,
			'body'       => isset( $source_tpl['body'] ) ? $source_tpl['body'] : '',
			'subject_en' => isset( $source_tpl['subject_en'] ) ? $source_tpl['subject_en'] : $name,
			'body_en'    => isset( $source_tpl['body_en'] ) ? $source_tpl['body_en'] : '',
		);

		update_option( 'sodastma_email_templates', $all_templates );

		return $id;
	}

	/**
	 * Löscht eine benutzerdefinierte Vorlage.
	 *
	 * @param string $id
	 * @return bool
	 */
	public static function delete_custom_type( $id ) {
		$custom = self::get_custom_types();
		if ( ! isset( $custom[ $id ] ) ) {
			return false;
		}

		unset( $custom[ $id ] );
		update_option( 'sodastma_email_custom_types', $custom );

		$all = get_option( 'sodastma_email_templates', array() );
		if ( is_array( $all ) && isset( $all[ $id ] ) ) {
			unset( $all[ $id ] );
			update_option( 'sodastma_email_templates', $all );
		}

		return true;
	}

	/**
	 * Standardvorlagen für alle Typen auf Deutsch und Englisch.
	 *
	 * @return array
	 */
	public static function get_default_templates() {
		$templates = array(
			self::TYPE_GUEST_NEW_RESERVATION => array(
				'enabled'    => 1,
				'is_html'    => 1,
				'subject'    => 'Neue Reservierung für Ferienwohnung Musterberg (#[ID])',
				'body'       => "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Neue Reservierung</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hallo [thename],</p>\n                \n                <p>vielen Dank für deine Reservierung! Wir haben deine Buchung erhalten und bearbeiten sie schnellstmöglich. Du erhältst in Kürze weitere Informationen von uns.</p>\n\n                <h3 style=\"color: #2b7a78;\">Deine Reservierungsdetails:</h3>\n                <p><strong>ID:</strong> [ID]<br>\n                <strong>Anreise:</strong> [arrival]<br>\n                <strong>Abreise:</strong> [departure]<br>\n                <strong>Gäste:</strong> [adults] Erwachsener, [children] Kinder, [custom id=\"1\"]<br>\n                <strong>Sonstiges:</strong> [custom id=\"18\"]  [custom id=\"19\"]<br>\n                <strong>Gesamtpreis:</strong> [price]</p>\n\n                <p>Solltest du Fragen haben, stehen wir dir jederzeit zur Verfügung.</p>\n\n                <p>Viele Grüße,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
				'subject_en' => 'New reservation for Ferienwohnung Musterberg (#[ID])',
				'body_en'    => "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>New Reservation</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hello [thename],</p>\n                \n                <p>Thank you for your reservation! We have received your booking and will process it as soon as possible. You will receive further information shortly.</p>\n\n                <h3 style=\"color: #2b7a78;\">Your reservation details:</h3>\n                <p><strong>ID:</strong> [ID]<br>\n                <strong>Arrival:</strong> [arrival]<br>\n                <strong>Departure:</strong> [departure]<br>\n                <strong>Guests:</strong> [adults] Adults, [children] Children, [custom id=\"1\"]<br>\n                <strong>Other:</strong> [custom id=\"18\"]  [custom id=\"19\"]<br>\n                <strong>Total price:</strong> [price]</p>\n\n                <p>If you have any questions, please feel free to contact us at any time.</p>\n\n                <p>Kind regards,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
			),
			self::TYPE_ADMIN_NEW_RESERVATION => array(
				'enabled'    => 1,
				'is_html'    => 1,
				'subject'    => 'Neue Reservierung eingegangen: #[ID] – [thename]',
				'body'       => "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Neue Reservierung</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hallo Admin,</p>\n                <p>es ist eine neue Reservierung über die Website eingegangen:</p>\n                <h3 style=\"color: #2b7a78;\">Reservierungsdetails:</h3>\n                <p><strong>Buchungsnummer:</strong> #[ID]<br>\n                <strong>Unterkunft:</strong> [resource] ([resource-space])<br>\n                <strong>Gast:</strong> [thename] ([email])<br>\n                <strong>Anreise:</strong> [arrival]<br>\n                <strong>Abreise:</strong> [departure]<br>\n                <strong>Gäste:</strong> [adults] Erwachsene, [children] Kinder<br>\n                <strong>Gesamtpreis:</strong> [price]</p>\n                <p>[notes]</p>\n                <p><a href=\"[editlink]\" style=\"display:inline-block; padding:10px 18px; background-color:#2b7a78; color:#ffffff; text-decoration:none; border-radius:4px;\">Buchung im Dashboard öffnen</a></p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
				'subject_en' => 'New reservation received: #[ID] – [thename]',
				'body_en'    => "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>New Reservation</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hello Admin,</p>\n                <p>A new reservation has been placed on the website:</p>\n                <h3 style=\"color: #2b7a78;\">Reservation details:</h3>\n                <p><strong>Booking ID:</strong> #[ID]<br>\n                <strong>Accommodation:</strong> [resource] ([resource-space])<br>\n                <strong>Guest:</strong> [thename] ([email])<br>\n                <strong>Arrival:</strong> [arrival]<br>\n                <strong>Departure:</strong> [departure]<br>\n                <strong>Guests:</strong> [adults] Adults, [children] Children<br>\n                <strong>Total price:</strong> [price]</p>\n                <p>[notes]</p>\n                <p><a href=\"[editlink]\" style=\"display:inline-block; padding:10px 18px; background-color:#2b7a78; color:#ffffff; text-decoration:none; border-radius:4px;\">Open booking in Dashboard</a></p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
			),
			self::TYPE_GUEST_APPROVAL        => array(
				'enabled'    => 1,
				'is_html'    => 1,
				'subject'    => 'Deine Reservierung #[ID] wurde bestätigt!',
				'body'       => "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Reservierungsbestätigung</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hallo [thename],</p>\n                <p>wir freuen uns, dir mitteilen zu können, dass deine Reservierung verbindlich bestätigt wurde!</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Buchungsübersicht:</h3>\n                <p><strong>Buchungsnummer:</strong> #[ID]<br>\n                <strong>Unterkunft:</strong> [resource] ([resource-space])<br>\n                <strong>Anreise:</strong> [arrival]<br>\n                <strong>Abreise:</strong> [departure]<br>\n                <strong>Gäste:</strong> [adults] Erwachsene, [children] Kinder<br>\n                <strong>Gesamtpreis:</strong> [price]</p>\n                <p>Wir freuen uns sehr auf deinen Besuch!</p>\n                <p>Viele Grüße,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
				'subject_en' => 'Your reservation #[ID] has been confirmed!',
				'body_en'    => "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Reservation Confirmed</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hello [thename],</p>\n                <p>We are delighted to confirm your reservation!</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Booking overview:</h3>\n                <p><strong>Booking ID:</strong> #[ID]<br>\n                <strong>Accommodation:</strong> [resource] ([resource-space])<br>\n                <strong>Arrival:</strong> [arrival]<br>\n                <strong>Departure:</strong> [departure]<br>\n                <strong>Guests:</strong> [adults] Adults, [children] Children<br>\n                <strong>Total price:</strong> [price]</p>\n                <p>We are looking forward to welcoming you!</p>\n                <p>Kind regards,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
			),
			self::TYPE_GUEST_REJECTION       => array(
				'enabled'    => 1,
				'is_html'    => 1,
				'subject'    => 'Rückmeldung zu deiner Reservierungsanfrage #[ID]',
				'body'       => "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Reservierungsanfrage</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hallo [thename],</p>\n                <p>vielen Dank für dein Interesse an unserer Ferienwohnung. Leider müssen wir dir mitteilen, dass wir deine Reservierungsanfrage für den Zeitraum vom [arrival] bis [departure] nicht annehmen können.</p>\n                <p>[adminmessage]</p>\n                <p>Gerne kannst du einen alternativen Reisezeitraum anfragen.</p>\n                <p>Viele Grüße,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
				'subject_en' => 'Regarding your reservation request #[ID]',
				'body_en'    => "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Reservation Request</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hello [thename],</p>\n                <p>Thank you for your interest in our apartment. Unfortunately, we cannot accept your reservation request for the period from [arrival] to [departure].</p>\n                <p>[adminmessage]</p>\n                <p>You are very welcome to request an alternative travel period.</p>\n                <p>Kind regards,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
			),
			self::TYPE_GUEST_BOOKING_CHANGED => array(
				'enabled'    => 1,
				'is_html'    => 1,
				'subject'    => 'Deine Reservierung #[ID] wurde aktualisiert',
				'body'       => "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Aktualisierung deiner Reservierung</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hallo [thename],</p>\n                <p>deine Reservierung wurde soeben aktualisiert. Hier sind die aktuellen Details deiner Buchung:</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Aktuelle Reservierungsdetails:</h3>\n                <p><strong>Buchungsnummer:</strong> #[ID]<br>\n                <strong>Unterkunft:</strong> [resource] ([resource-space])<br>\n                <strong>Anreise:</strong> [arrival]<br>\n                <strong>Abreise:</strong> [departure]<br>\n                <strong>Gäste:</strong> [adults] Erwachsene, [children] Kinder<br>\n                <strong>Gesamtpreis:</strong> [price]</p>\n                <p>Solltest du Fragen haben, melde dich jederzeit gerne bei uns.</p>\n                <p>Viele Grüße,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
				'subject_en' => 'Your reservation #[ID] has been updated',
				'body_en'    => "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Reservation Updated</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hello [thename],</p>\n                <p>Your reservation has just been updated. Here are the latest details of your stay:</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Current reservation details:</h3>\n                <p><strong>Booking ID:</strong> #[ID]<br>\n                <strong>Accommodation:</strong> [resource] ([resource-space])<br>\n                <strong>Arrival:</strong> [arrival]<br>\n                <strong>Departure:</strong> [departure]<br>\n                <strong>Guests:</strong> [adults] Adults, [children] Children<br>\n                <strong>Total price:</strong> [price]</p>\n                <p>Please let us know if you have any questions.</p>\n                <p>Kind regards,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
			),
			self::TYPE_GUEST_DASHBOARD_MSG   => array(
				'enabled'    => 1,
				'is_html'    => 1,
				'subject'    => 'Nachricht zu deiner Reservierung #[ID]',
				'body'       => "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Nachricht zu deiner Reservierung</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hallo [thename],</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Deine Buchungsübersicht:</h3>\n                <p><strong>Buchungsnummer:</strong> #[ID]<br>\n                <strong>Unterkunft:</strong> [resource] ([resource-space])<br>\n                <strong>Anreise:</strong> [arrival]<br>\n                <strong>Abreise:</strong> [departure]<br>\n                <strong>Gesamtpreis:</strong> [price]</p>\n                <p>Viele Grüße,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
				'subject_en' => 'Message regarding your reservation #[ID]',
				'body_en'    => "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Message Regarding Reservation</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hello [thename],</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Your booking overview:</h3>\n                <p><strong>Booking ID:</strong> #[ID]<br>\n                <strong>Accommodation:</strong> [resource] ([resource-space])<br>\n                <strong>Arrival:</strong> [arrival]<br>\n                <strong>Departure:</strong> [departure]<br>\n                <strong>Total price:</strong> [price]</p>\n                <p>Kind regards,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
			),
			self::TYPE_GUEST_PAYMENT_RECEIVED => array(
				'enabled'    => 1,
				'is_html'    => 1,
				'subject'    => 'Zahlungsbestätigung zu deiner Reservierung #[ID]',
				'body'       => "<!DOCTYPE html>\n<html lang=\"de\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Zahlungsbestätigung</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hallo [thename],</p>\n                <p>vielen Dank für deine Zahlung! Wir haben deine Zahlung erhalten.</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Deine Buchungsübersicht:</h3>\n                <p><strong>Buchungsnummer:</strong> #[ID]<br>\n                <strong>Unterkunft:</strong> [resource] ([resource-space])<br>\n                <strong>Anreise:</strong> [arrival]<br>\n                <strong>Abreise:</strong> [departure]<br>\n                <strong>Gesamtpreis:</strong> [price]<br>\n                <strong>Bisher bezahlt:</strong> [paid]<br>\n                <strong>Offener Betrag:</strong> [due]</p>\n                <p>Viele Grüße,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
				'subject_en' => 'Payment confirmation for your reservation #[ID]',
				'body_en'    => "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n    <meta charset=\"UTF-8\">\n    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n    <title>Payment Confirmation</title>\n</head>\n<body style=\"font-family: Arial, sans-serif; line-height: 1.6; color: #333;\">\n    <table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\">\n        <tr>\n            <td>\n                <p>Hello [thename],</p>\n                <p>Thank you for your payment, we are looking forward to your visit!</p>\n                <p>[adminmessage]</p>\n                <h3 style=\"color: #2b7a78;\">Your booking overview:</h3>\n                <p><strong>Booking ID:</strong> #[ID]<br>\n                <strong>Accommodation:</strong> [resource] ([resource-space])<br>\n                <strong>Period:</strong> [arrival] to [departure]<br>\n                <strong>Total price:</strong> [price]<br>\n                <strong>Paid so far:</strong> [paid]<br>\n                <strong>Outstanding balance:</strong> [due]</p>\n                <p>Please let us know if you have any questions.</p>\n                <p>Kind regards,<br>Familie Mustermann</p>\n            </td>\n        </tr>\n    </table>\n</body>\n</html>",
			),
		);

		$templates = apply_filters( 'sodastma_email_default_templates', $templates );

		return self::localize_default_templates( $templates );
	}

	/**
	 * Wählt die passende Werksvorlage für die Website-Sprache.
	 *
	 * Die mitgelieferten Vorlagentexte gibt es nur auf Deutsch und Englisch. Läuft die Website
	 * in einer anderen Sprache, ist die englische Fassung der brauchbarere Startpunkt als die
	 * deutsche -- sie bekommt dann die Basisfassung und einen Hinweis in der ersten Zeile, dass
	 * der Betreiber alle Vorlagen übersetzen muss. Gespeicherte eigene Vorlagen sind davon nicht
	 * betroffen, get_templates() legt sie über diese Defaults.
	 *
	 * @param array $templates
	 * @return array
	 */
	private static function localize_default_templates( $templates ) {
		$base = Sodastma_I18n::base_locale();

		// Deutsch ist die Quellsprache der Werksvorlagen -- nichts zu tun.
		if ( 'de_DE' === $base ) {
			return $templates;
		}

		// Auf einer englischen Website ist die mitgelieferte englische Fassung bereits die
		// richtige Basis; ein Übersetzungshinweis wäre dort unsinnig.
		$needs_notice = ( 'en_US' !== $base );

		foreach ( $templates as $type => $tpl ) {
			if ( empty( $tpl['body_en'] ) && empty( $tpl['subject_en'] ) ) {
				continue;
			}
			if ( ! empty( $tpl['subject_en'] ) ) {
				$templates[ $type ]['subject'] = $tpl['subject_en'];
			}
			if ( ! empty( $tpl['body_en'] ) ) {
				$templates[ $type ]['body'] = $needs_notice
					? self::prepend_translation_notice( $tpl['body_en'], ! empty( $tpl['is_html'] ) )
					: $tpl['body_en'];
			}
		}

		return $templates;
	}

	/**
	 * Stellt den Übersetzungshinweis als erste Zeile vor den Vorlagentext.
	 *
	 * @param string $body
	 * @param bool   $is_html
	 * @return string
	 */
	private static function prepend_translation_notice( $body, $is_html ) {
		$notice = __( 'Hinweis: Diese Vorlage ist eine englische Standardfassung. Bitte übersetze alle Vorlagen in die Sprache deiner Website, bevor du sie an Gäste sendest.', 'sodala-stay-manager' );

		if ( ! $is_html ) {
			return $notice . "\n\n" . $body;
		}

		$html = '<p style="margin: 0 0 16px; padding: 12px; background: #fdf3e3; border-left: 4px solid #9a5f16; color: #5c4418;">'
			. esc_html( $notice ) . '</p>';

		// Direkt hinter das oeffnende <body>-Tag, damit der Hinweis wirklich die erste sichtbare
		// Zeile ist -- die Werksvorlagen sind vollstaendige HTML-Dokumente.
		$patched = preg_replace( '/(<body\b[^>]*>)/i', '$1' . "\n" . $html, $body, 1, $count );

		return $count ? $patched : $html . $body;
	}

	/**
	 * Holt alle Vorlagen (gespeicherte Einstellungen gemerged mit Defaults).
	 *
	 * @return array
	 */
	public static function get_templates() {
		$defaults = self::get_default_templates();
		$saved    = get_option( 'sodastma_email_templates', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$result = array();
		foreach ( $defaults as $type => $def ) {
			$s = $saved[ $type ] ?? array();
			$result[ $type ] = array(
				'enabled'    => isset( $s['enabled'] ) ? (int) $s['enabled'] : $def['enabled'],
				'is_html'    => isset( $s['is_html'] ) ? (int) $s['is_html'] : $def['is_html'],
				'subject'    => isset( $s['subject'] ) ? (string) $s['subject'] : $def['subject'],
				'body'       => isset( $s['body'] ) ? (string) $s['body'] : $def['body'],
				'subject_en' => isset( $s['subject_en'] ) ? (string) $s['subject_en'] : $def['subject_en'],
				'body_en'    => isset( $s['body_en'] ) ? (string) $s['body_en'] : $def['body_en'],
			);
		}

		// Benutzerdefinierte Vorlagen hinzufügen
		$custom_types = self::get_custom_types();
		foreach ( $custom_types as $cid => $cinfo ) {
			$s = $saved[ $cid ] ?? array();
			$result[ $cid ] = array(
				'enabled'    => isset( $s['enabled'] ) ? (int) $s['enabled'] : 1,
				'is_html'    => isset( $s['is_html'] ) ? (int) $s['is_html'] : 1,
				'subject'    => isset( $s['subject'] ) ? (string) $s['subject'] : $cinfo['name'],
				'body'       => isset( $s['body'] ) ? (string) $s['body'] : '',
				'subject_en' => isset( $s['subject_en'] ) ? (string) $s['subject_en'] : $cinfo['name'],
				'body_en'    => isset( $s['body_en'] ) ? (string) $s['body_en'] : '',
			);
		}

		return $result;
	}

	/**
	 * Liefert eine einzelne Vorlage.
	 *
	 * @param string $type
	 * @return array
	 */
	public static function get_template( $type ) {
		$all = self::get_templates();
		if ( isset( $all[ $type ] ) ) {
			return $all[ $type ];
		}
		$defs = self::get_default_templates();
		return $defs[ $type ] ?? array(
			'enabled'    => 1,
			'is_html'    => 1,
			'subject'    => '',
			'body'       => '',
			'subject_en' => '',
			'body_en'    => '',
		);
	}

	/**
	 * Bereinigt eine vollständige HTML-E-Mail-Vorlage per wp_kses(), bewahrt dabei aber
	 * Dokument-Tags (<!DOCTYPE html>, <html>, <head>, <meta>, <title>, <body>, <style>)
	 * sowie klassische Tabellen-Attribute, die wp_kses_post() sonst herausfiltern würde.
	 *
	 * @param string $html
	 * @return string
	 */
	public static function sanitize_email_html( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$has_doctype = false;
		if ( preg_match( '/\A\s*<!DOCTYPE\s+html(?:\s+(?:PUBLIC|SYSTEM)(?:\s+"[^"<>\[\]]*"){1,2})?\s*>\s*/i', $html, $matches ) ) {
			$has_doctype = true;
			$html        = substr( $html, strlen( $matches[0] ) );
		}

		$allowed = wp_kses_allowed_html( 'post' );

		$allowed['html']  = array( 'lang' => true, 'dir' => true, 'xmlns' => true );
		$allowed['head']  = array();
		$allowed['meta']  = array( 'charset' => true, 'name' => true, 'content' => true, 'http-equiv' => true );
		$allowed['title'] = array();
		$allowed['body']  = array( 'style' => true, 'class' => true, 'bgcolor' => true );
		$allowed['style'] = array( 'type' => true );

		$table_attrs = array(
			'cellpadding' => true,
			'cellspacing' => true,
			'border'      => true,
			'width'       => true,
			'height'      => true,
			'align'       => true,
			'valign'      => true,
			'bgcolor'     => true,
			'style'       => true,
			'class'       => true,
		);
		foreach ( array( 'table', 'tr', 'td', 'th' ) as $tag ) {
			$allowed[ $tag ] = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] )
				? array_merge( $allowed[ $tag ], $table_attrs )
				: $table_attrs;
		}

		$clean = wp_kses( $html, $allowed );
		return $has_doctype ? "<!DOCTYPE html>\n" . $clean : $clean;
	}

	/**
	 * Speichert Vorlagen.
	 *
	 * @param array $templates
	 */
	public static function save_templates( $templates ) {
		if ( ! is_array( $templates ) ) {
			return;
		}

		$current = self::get_templates();
		foreach ( $templates as $type => $tpl ) {
			$type = sanitize_key( $type );
			if ( ! isset( $current[ $type ] ) || ! is_array( $tpl ) ) {
				continue;
			}
			// Erwartet bereits ent-slashte Werte (der Aufrufer ruft wp_unslash() genau einmal auf) --
			// ein zweites wp_unslash() hier würde jeden Backslash im Vorlagentext verschlucken.
			// Jedes Feld wird einzeln bereinigt; Nicht-Strings (manipulierte Anfragen) werden zu ''.
			$current[ $type ]['enabled']    = ! empty( $tpl['enabled'] ) ? 1 : 0;
			$current[ $type ]['is_html']    = ! empty( $tpl['is_html'] ) ? 1 : 0;
			$current[ $type ]['subject']    = isset( $tpl['subject'] ) && is_string( $tpl['subject'] ) ? sanitize_text_field( $tpl['subject'] ) : '';
			// Browser normalisieren Zeilenumbrüche beim Absenden zu \r\n -- zurück auf \n, wie sie
			// vorher aus dem JSON-Feld ankamen, damit gespeicherte Bodies sich nicht verändern.
			$current[ $type ]['body']       = isset( $tpl['body'] ) && is_string( $tpl['body'] ) ? self::sanitize_email_html( str_replace( "\r\n", "\n", $tpl['body'] ) ) : '';
			$current[ $type ]['subject_en'] = isset( $tpl['subject_en'] ) && is_string( $tpl['subject_en'] ) ? sanitize_text_field( $tpl['subject_en'] ) : '';
			$current[ $type ]['body_en']    = isset( $tpl['body_en'] ) && is_string( $tpl['body_en'] ) ? self::sanitize_email_html( str_replace( "\r\n", "\n", $tpl['body_en'] ) ) : '';

			// Übersetzungstabellen-Synchronisation (Sodastma_Translation)
			$obj_id = abs( crc32( $type ) );
			Sodastma_Translation::save( 'email_template', $obj_id, 'subject', 'en_US', $current[ $type ]['subject_en'] );
			Sodastma_Translation::save( 'email_template', $obj_id, 'body', 'en_US', $current[ $type ]['body_en'] );
		}

		update_option( 'sodastma_email_templates', $current );
	}

	/**
	 * Verfügbare Platzhalter für den Editor.
	 *
	 * @return array
	 */
	public static function get_available_placeholders() {
		$placeholders = array(
			'reservation' => array(
				'label' => __( 'Reservierung', 'sodala-stay-manager' ),
				'tags'  => array(
					'[ID]'             => __( 'Buchungsnummer (ID)', 'sodala-stay-manager' ),
					'[arrival]'        => __( 'Anreisedatum', 'sodala-stay-manager' ),
					'[departure]'      => __( 'Abreisedatum', 'sodala-stay-manager' ),
					'[adults]'         => __( 'Erwachsene (nur Zahl)', 'sodala-stay-manager' ),
					'[adults_text]'    => __( 'Erwachsene inkl. Text (z. B. "1 Erwachsener" / "2 Erwachsene")', 'sodala-stay-manager' ),
					'[children]'       => __( 'Kinder (nur Zahl)', 'sodala-stay-manager' ),
					'[children_text]'  => __( 'Kinder inkl. Text (z. B. "1 Kind" / "2 Kinder")', 'sodala-stay-manager' ),
					'[persons]'        => __( 'Personen gesamt', 'sodala-stay-manager' ),
					'[nights]'         => __( 'Anzahl Nächte', 'sodala-stay-manager' ),
					'[status]'         => __( 'Status', 'sodala-stay-manager' ),
					'[resource]'       => __( 'Unterkunft / Wohnung', 'sodala-stay-manager' ),
					'[resource-space]' => __( 'Zugeordnete Einheit', 'sodala-stay-manager' ),
					'[editlink]'       => __( 'Admin-Link zur Buchung', 'sodala-stay-manager' ),
				),
			),
			'guest'       => array(
				'label' => __( 'Gast & Adresse', 'sodala-stay-manager' ),
				'tags'  => array(
					'[thename]'      => __( 'Name des Gasts', 'sodala-stay-manager' ),
					'[thefirstname]' => __( 'Vorname des Gasts (erstes Wort)', 'sodala-stay-manager' ),
					'[thelastname]'  => __( 'Nachname des Gasts', 'sodala-stay-manager' ),
					'[email]'        => __( 'E-Mail-Adresse', 'sodala-stay-manager' ),
					'[street]'  => __( 'Straße und Hausnummer', 'sodala-stay-manager' ),
					'[zip]'     => __( 'Postleitzahl', 'sodala-stay-manager' ),
					'[city]'    => __( 'Ort', 'sodala-stay-manager' ),
					'[country]' => __( 'Land', 'sodala-stay-manager' ),
					'[notes]'   => __( 'Nachricht des Gasts', 'sodala-stay-manager' ),
				),
			),
			'price'       => array(
				'label' => __( 'Preise & Zahlung', 'sodala-stay-manager' ),
				'tags'  => array(
					'[price]'           => __( 'Gesamtpreis', 'sodala-stay-manager' ),
					'[paid]'            => __( 'Bereits bezahlt', 'sodala-stay-manager' ),
					'[due]'             => __( 'Offener Restbetrag', 'sodala-stay-manager' ),
					'[duedate]'         => __( 'Fälligkeitsdatum der Zahlung', 'sodala-stay-manager' ),
					'[balance_duedate]' => __( 'Fälligkeitsdatum der Restzahlung (vor Anreise)', 'sodala-stay-manager' ),
				),
			),
			'system'      => array(
				'label' => __( 'System & Sonstiges', 'sodala-stay-manager' ),
				'tags'  => array(
					'[adminmessage]' => __( 'Admin-Nachricht (Freitext)', 'sodala-stay-manager' ),
					'[site_name]'    => __( 'Website-Name', 'sodala-stay-manager' ),
					'[date]'         => __( 'Aktuelles Datum', 'sodala-stay-manager' ),
					'[customs]'      => __( 'Alle Zusatzfelder', 'sodala-stay-manager' ),
				),
			),
		);

		// Dynamische benutzerdefinierte Felder
		$custom_fields = Sodastma_Custom_Field::all();
		if ( ! empty( $custom_fields ) ) {
			$custom_tags = array();
			foreach ( $custom_fields as $cf ) {
				$custom_tags[ '[custom id="' . $cf->id . '"]' ] = $cf->label;
				if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $cf->field_type ) {
					/* translators: %s: Name des Feldes */
					$custom_tags[ '[custom_text id="' . $cf->id . '"]' ] = sprintf( __( '%s (nur Text wenn gewählt, sonst leer)', 'sodala-stay-manager' ), $cf->label );
				}
			}
			$placeholders['custom'] = array(
				'label' => __( 'Benutzerdefinierte Felder', 'sodala-stay-manager' ),
				'tags'  => $custom_tags,
			);
		}

		return apply_filters( 'sodastma_email_placeholders', $placeholders );
	}

	/**
	 * Vordefinierte Textbausteine für schnelles Einfügen.
	 *
	 * @return array
	 */
	public static function get_text_modules() {
		$modules = array(
			'details'  => array(
				'name'    => __( 'Reservierungsdetails (HTML-Block)', 'sodala-stay-manager' ),
				'content' => "<h3 style=\"color: #2b7a78;\">Deine Reservierungsdetails:</h3>\n<p><strong>ID:</strong> [ID]<br>\n<strong>Anreise:</strong> [arrival]<br>\n<strong>Abreise:</strong> [departure]<br>\n<strong>Gäste:</strong> [adults] Erwachsener, [children] Kinder<br>\n<strong>Gesamtpreis:</strong> [price]</p>",
			),
			'address'  => array(
				'name'    => __( 'Gast-Adresse (HTML-Block)', 'sodala-stay-manager' ),
				'content' => "<p><strong>Anschrift:</strong><br>[street]<br>[zip] [city]<br>[country]</p>",
			),
			'payment'  => array(
				'name'    => __( 'Zahlungsübersicht (HTML-Block)', 'sodala-stay-manager' ),
				'content' => "<p><strong>Gesamtpreis:</strong> [price]<br>\n<strong>Bereits bezahlt:</strong> [paid]<br>\n<strong>Offener Restbetrag:</strong> [due]</p>",
			),
			'greeting' => array(
				'name'    => __( 'Grußformel & Kontakt', 'sodala-stay-manager' ),
				'content' => "<p>Solltest du Fragen haben, stehen wir dir jederzeit gerne zur Verfügung.</p>\n<p>Viele Grüße,<br>[site_name]</p>",
			),
		);

		return apply_filters( 'sodastma_email_text_modules', $modules );
	}

	/**
	 * Gibt das Sprachkürzel der Hauptsprache zurück (z. B. 'de').
	 *
	 * @return string
	 */
	public static function get_base_language_code() {
		// Bewusst die Website-Sprache, nicht get_locale(): Im Admin liefert get_locale() die
		// Profilsprache des angemeldeten Benutzers. Welche Sprache die Basisfassung der
		// Betreibertexte hat, haengt aber an der Website, nicht am Benutzer.
		return strtolower( substr( Sodastma_I18n::base_locale(), 0, 2 ) );
	}

	/**
	 * Gibt die Bezeichnung der Hauptsprache zurück (z. B. 'Deutsch', 'Italienisch').
	 *
	 * @return string
	 */
	public static function get_base_language_name() {
		$code  = self::get_base_language_code();
		$names = array(
			'de' => __( 'Deutsch', 'sodala-stay-manager' ),
			'it' => __( 'Italienisch', 'sodala-stay-manager' ),
			'fr' => __( 'Französisch', 'sodala-stay-manager' ),
			'es' => __( 'Spanisch', 'sodala-stay-manager' ),
			'nl' => __( 'Niederländisch', 'sodala-stay-manager' ),
			'pl' => __( 'Polnisch', 'sodala-stay-manager' ),
			'en' => __( 'Englisch', 'sodala-stay-manager' ),
			'ja' => __( 'Japanisch', 'sodala-stay-manager' ),
			'pt' => __( 'Portugiesisch', 'sodala-stay-manager' ),
		);
		return $names[ $code ] ?? strtoupper( $code );
	}

	/**
	 * Gibt das Flaggen-Emoji der Hauptsprache zurück.
	 *
	 * @return string
	 */
	public static function get_base_language_flag() {
		$code  = self::get_base_language_code();
		$flags = array(
			'de' => '🇩🇪',
			'it' => '🇮🇹',
			'fr' => '🇫🇷',
			'es' => '🇪🇸',
			'nl' => '🇳🇱',
			'pl' => '🇵🇱',
			'en' => '🇬🇧',
			'ja' => '🇯🇵',
			'pt' => '🇧🇷',
		);
		return $flags[ $code ] ?? '🌐';
	}

	/**
	 * Ermittelt die Standard-Ländercodes für die Hauptsprache.
	 * Für Deutsch: DE, AT, CH
	 * Für Italienisch: IT
	 * Für Französisch: FR
	 * Für Spanisch: ES
	 * Für Niederländisch: NL
	 * usw.
	 *
	 * @return array
	 */
	public static function get_default_primary_countries() {
		// Website-Sprache, nicht get_locale(): welche Länder die Hauptsprache bekommen, hängt
		// an der Website, nicht an der Profilsprache des gerade angemeldeten Admins.
		$locale = Sodastma_I18n::base_locale();
		$lang   = strtolower( substr( (string) $locale, 0, 2 ) );

		switch ( $lang ) {
			case 'de':
				return array( 'DE', 'AT', 'CH' );
			case 'it':
				return array( 'IT' );
			case 'fr':
				return array( 'FR' );
			case 'es':
				return array( 'ES' );
			case 'nl':
				return array( 'NL' );
			case 'pl':
				return array( 'PL' );
			case 'en':
				return array( 'GB', 'US' );
			case 'ja':
				return array( 'JP' );
			case 'pt':
				return array( 'BR', 'PT' );
			default:
				if ( strlen( $locale ) >= 5 && '_' === $locale[2] ) {
					$country = strtoupper( substr( $locale, 3, 2 ) );
					if ( ! empty( $country ) ) {
						return array( $country );
					}
				}
				return array( 'DE', 'AT', 'CH' );
		}
	}

	/**
	 * Gibt die konfigurierten Ländercodes für die Hauptsprache zurück.
	 *
	 * @return array
	 */
	public static function get_primary_countries() {
		$saved = get_option( 'sodastma_email_auto_lang_countries', null );
		// Die Einstellungsseite speichert einen String, eine eingespielte Sicherung kann aber ein
		// Array enthalten (JSON). Beides ist zulässig -- die Array-Prüfung muss deshalb VOR der
		// Leerprüfung stehen: `(string) $saved` auf einem Array löste sonst bei jedem Aufruf eine
		// "Array to string conversion"-Warnung aus, obwohl der Zweig darunter Arrays längst kann.
		if ( is_array( $saved ) ) {
			$list = $saved;
		} elseif ( null !== $saved && '' !== trim( (string) $saved ) ) {
			$list = explode( ',', (string) $saved );
		} else {
			$list = array();
		}

		if ( ! empty( $list ) ) {
			$clean = array_values( array_filter( array_map( 'strtoupper', array_map( 'trim', $list ) ) ) );
			if ( ! empty( $clean ) ) {
				return $clean;
			}
		}

		return self::get_default_primary_countries();
	}

	/**
	 * Gibt die Ländercodes als kommagetrennten String zurück (z. B. "DE, AT, CH").
	 *
	 * @return string
	 */
	public static function get_primary_countries_string() {
		return implode( ', ', self::get_primary_countries() );
	}

	/**
	 * Gibt die vollständige Liste bekannter ISO-3166-1 Alpha-2 Länder mit deutschem Namen und Flaggen-Emoji zurück.
	 *
	 * @return array<string, array{name: string, flag: string}>
	 */
	public static function get_known_countries() {
		return array(
			// D-A-CH & Zentraleuropa
			'DE' => array( 'name' => __( 'Deutschland', 'sodala-stay-manager' ), 'flag' => '🇩🇪' ),
			'AT' => array( 'name' => __( 'Österreich', 'sodala-stay-manager' ), 'flag' => '🇦🇹' ),
			'CH' => array( 'name' => __( 'Schweiz', 'sodala-stay-manager' ), 'flag' => '🇨🇭' ),
			'LI' => array( 'name' => __( 'Liechtenstein', 'sodala-stay-manager' ), 'flag' => '🇱🇮' ),
			'LU' => array( 'name' => __( 'Luxemburg', 'sodala-stay-manager' ), 'flag' => '🇱🇺' ),
			'NL' => array( 'name' => __( 'Niederlande', 'sodala-stay-manager' ), 'flag' => '🇳🇱' ),
			'BE' => array( 'name' => __( 'Belgien', 'sodala-stay-manager' ), 'flag' => '🇧🇪' ),
			'FR' => array( 'name' => __( 'Frankreich', 'sodala-stay-manager' ), 'flag' => '🇫🇷' ),
			'MC' => array( 'name' => __( 'Monaco', 'sodala-stay-manager' ), 'flag' => '🇲🇨' ),

			// Südeuropa
			'IT' => array( 'name' => __( 'Italien', 'sodala-stay-manager' ), 'flag' => '🇮🇹' ),
			'ES' => array( 'name' => __( 'Spanien', 'sodala-stay-manager' ), 'flag' => '🇪🇸' ),
			'PT' => array( 'name' => __( 'Portugal', 'sodala-stay-manager' ), 'flag' => '🇵🇹' ),
			'AD' => array( 'name' => __( 'Andorra', 'sodala-stay-manager' ), 'flag' => '🇦🇩' ),
			'SM' => array( 'name' => __( 'San Marino', 'sodala-stay-manager' ), 'flag' => '🇸🇲' ),
			'VA' => array( 'name' => __( 'Vatikanstadt', 'sodala-stay-manager' ), 'flag' => '🇻🇦' ),
			'GR' => array( 'name' => __( 'Griechenland', 'sodala-stay-manager' ), 'flag' => '🇬🇷' ),
			'CY' => array( 'name' => __( 'Zypern', 'sodala-stay-manager' ), 'flag' => '🇨🇾' ),
			'MT' => array( 'name' => __( 'Malta', 'sodala-stay-manager' ), 'flag' => '🇲🇹' ),

			// Nordeuropa
			'DK' => array( 'name' => __( 'Dänemark', 'sodala-stay-manager' ), 'flag' => '🇩🇰' ),
			'SE' => array( 'name' => __( 'Schweden', 'sodala-stay-manager' ), 'flag' => '🇸🇪' ),
			'NO' => array( 'name' => __( 'Norwegen', 'sodala-stay-manager' ), 'flag' => '🇳🇴' ),
			'FI' => array( 'name' => __( 'Finnland', 'sodala-stay-manager' ), 'flag' => '🇫🇮' ),
			'IS' => array( 'name' => __( 'Island', 'sodala-stay-manager' ), 'flag' => '🇮🇸' ),

			// West- & Osteuropa / Baltikum / Balkan
			'GB' => array( 'name' => __( 'Großbritannien', 'sodala-stay-manager' ), 'flag' => '🇬🇧' ),
			'UK' => array( 'name' => __( 'Großbritannien', 'sodala-stay-manager' ), 'flag' => '🇬🇧' ),
			'IE' => array( 'name' => __( 'Irland', 'sodala-stay-manager' ), 'flag' => '🇮🇪' ),
			'PL' => array( 'name' => __( 'Polen', 'sodala-stay-manager' ), 'flag' => '🇵🇱' ),
			'CZ' => array( 'name' => __( 'Tschechien', 'sodala-stay-manager' ), 'flag' => '🇨🇿' ),
			'SK' => array( 'name' => __( 'Slowakei', 'sodala-stay-manager' ), 'flag' => '🇸🇰' ),
			'HU' => array( 'name' => __( 'Ungarn', 'sodala-stay-manager' ), 'flag' => '🇭🇺' ),
			'SI' => array( 'name' => __( 'Slowenien', 'sodala-stay-manager' ), 'flag' => '🇸🇮' ),
			'HR' => array( 'name' => __( 'Kroatien', 'sodala-stay-manager' ), 'flag' => '🇭🇷' ),
			'BA' => array( 'name' => __( 'Bosnien & Herzegowina', 'sodala-stay-manager' ), 'flag' => '🇧🇦' ),
			'RS' => array( 'name' => __( 'Serbien', 'sodala-stay-manager' ), 'flag' => '🇷🇸' ),
			'ME' => array( 'name' => __( 'Montenegro', 'sodala-stay-manager' ), 'flag' => '🇲🇪' ),
			'MK' => array( 'name' => __( 'Nordmazedonien', 'sodala-stay-manager' ), 'flag' => '🇲🇰' ),
			'AL' => array( 'name' => __( 'Albanien', 'sodala-stay-manager' ), 'flag' => '🇦🇱' ),
			'BG' => array( 'name' => __( 'Bulgarien', 'sodala-stay-manager' ), 'flag' => '🇧🇬' ),
			'RO' => array( 'name' => __( 'Rumänien', 'sodala-stay-manager' ), 'flag' => '🇷🇴' ),
			'MD' => array( 'name' => __( 'Moldawien', 'sodala-stay-manager' ), 'flag' => '🇲🇩' ),
			'UA' => array( 'name' => __( 'Ukraine', 'sodala-stay-manager' ), 'flag' => '🇺🇦' ),
			'EE' => array( 'name' => __( 'Estland', 'sodala-stay-manager' ), 'flag' => '🇪🇪' ),
			'LV' => array( 'name' => __( 'Lettland', 'sodala-stay-manager' ), 'flag' => '🇱🇻' ),
			'LT' => array( 'name' => __( 'Litauen', 'sodala-stay-manager' ), 'flag' => '🇱🇹' ),
			'BY' => array( 'name' => __( 'Belarus', 'sodala-stay-manager' ), 'flag' => '🇧🇾' ),
			'RU' => array( 'name' => __( 'Russland', 'sodala-stay-manager' ), 'flag' => '🇷🇺' ),
			'XK' => array( 'name' => __( 'Kosovo', 'sodala-stay-manager' ), 'flag' => '🇽🇰' ),
			'TR' => array( 'name' => __( 'Türkei', 'sodala-stay-manager' ), 'flag' => '🇹🇷' ),

			// Amerika
			'US' => array( 'name' => __( 'Vereinigte Staaten (USA)', 'sodala-stay-manager' ), 'flag' => '🇺🇸' ),
			'CA' => array( 'name' => __( 'Kanada', 'sodala-stay-manager' ), 'flag' => '🇨🇦' ),
			'MX' => array( 'name' => __( 'Mexiko', 'sodala-stay-manager' ), 'flag' => '🇲🇽' ),
			'BR' => array( 'name' => __( 'Brasilien', 'sodala-stay-manager' ), 'flag' => '🇧🇷' ),
			'AR' => array( 'name' => __( 'Argentinien', 'sodala-stay-manager' ), 'flag' => '🇦🇷' ),
			'CL' => array( 'name' => __( 'Chile', 'sodala-stay-manager' ), 'flag' => '🇨🇱' ),
			'CO' => array( 'name' => __( 'Kolumbien', 'sodala-stay-manager' ), 'flag' => '🇨🇴' ),
			'PE' => array( 'name' => __( 'Peru', 'sodala-stay-manager' ), 'flag' => '🇵🇪' ),
			'UY' => array( 'name' => __( 'Uruguay', 'sodala-stay-manager' ), 'flag' => '🇺🇾' ),
			'CR' => array( 'name' => __( 'Costa Rica', 'sodala-stay-manager' ), 'flag' => '🇨🇷' ),

			// Asien & Ozeanien
			'AU' => array( 'name' => __( 'Australien', 'sodala-stay-manager' ), 'flag' => '🇦🇺' ),
			'NZ' => array( 'name' => __( 'Neuseeland', 'sodala-stay-manager' ), 'flag' => '🇳🇿' ),
			'JP' => array( 'name' => __( 'Japan', 'sodala-stay-manager' ), 'flag' => '🇯🇵' ),
			'CN' => array( 'name' => __( 'China', 'sodala-stay-manager' ), 'flag' => '🇨🇳' ),
			'KR' => array( 'name' => __( 'Südkorea', 'sodala-stay-manager' ), 'flag' => '🇰🇷' ),
			'IN' => array( 'name' => __( 'Indien', 'sodala-stay-manager' ), 'flag' => '🇮🇳' ),
			'SG' => array( 'name' => __( 'Singapur', 'sodala-stay-manager' ), 'flag' => '🇸🇬' ),
			'TH' => array( 'name' => __( 'Thailand', 'sodala-stay-manager' ), 'flag' => '🇹🇭' ),
			'VN' => array( 'name' => __( 'Vietnam', 'sodala-stay-manager' ), 'flag' => '🇻🇳' ),
			'ID' => array( 'name' => __( 'Indonesien', 'sodala-stay-manager' ), 'flag' => '🇮🇩' ),
			'MY' => array( 'name' => __( 'Malaysia', 'sodala-stay-manager' ), 'flag' => '🇲🇾' ),
			'PH' => array( 'name' => __( 'Philippinen', 'sodala-stay-manager' ), 'flag' => '🇵🇭' ),
			'TW' => array( 'name' => __( 'Taiwan', 'sodala-stay-manager' ), 'flag' => '🇹🇼' ),
			'HK' => array( 'name' => __( 'Hongkong', 'sodala-stay-manager' ), 'flag' => '🇭🇰' ),
			'IL' => array( 'name' => __( 'Israel', 'sodala-stay-manager' ), 'flag' => '🇮🇱' ),
			'AE' => array( 'name' => __( 'Ver. Arabische Emirate', 'sodala-stay-manager' ), 'flag' => '🇦🇪' ),
			'SA' => array( 'name' => __( 'Saudi-Arabien', 'sodala-stay-manager' ), 'flag' => '🇸🇦' ),

			// Afrika
			'ZA' => array( 'name' => __( 'Südafrika', 'sodala-stay-manager' ), 'flag' => '🇿🇦' ),
			'EG' => array( 'name' => __( 'Ägypten', 'sodala-stay-manager' ), 'flag' => '🇪🇬' ),
			'MA' => array( 'name' => __( 'Marokko', 'sodala-stay-manager' ), 'flag' => '🇲🇦' ),
			'TN' => array( 'name' => __( 'Tunesien', 'sodala-stay-manager' ), 'flag' => '🇹🇳' ),
			'NA' => array( 'name' => __( 'Namibia', 'sodala-stay-manager' ), 'flag' => '🇳🇦' ),
			'KE' => array( 'name' => __( 'Kenia', 'sodala-stay-manager' ), 'flag' => '🇰🇪' ),
			'MU' => array( 'name' => __( 'Mauritius', 'sodala-stay-manager' ), 'flag' => '🇲🇺' ),
			'SC' => array( 'name' => __( 'Seychellen', 'sodala-stay-manager' ), 'flag' => '🇸🇨' ),
		);
	}

	/**
	 * Prüft, ob ein Ländercode gültig und bekannt ist.
	 *
	 * @param string $country_code
	 * @return bool
	 */
	public static function is_valid_country( $country_code ) {
		$normalized = self::normalize_country_code( $country_code );
		$known      = self::get_known_countries();
		return isset( $known[ $normalized ] );
	}

	/**
	 * Liefert Länderinformationen (Code, Name, Flagge) oder null bei unbekanntem Code.
	 *
	 * @param string $country_code
	 * @return array{code: string, name: string, flag: string}|null
	 */
	public static function get_country_info( $country_code ) {
		$normalized = self::normalize_country_code( $country_code );
		$known      = self::get_known_countries();
		if ( isset( $known[ $normalized ] ) ) {
			return array(
				'code' => $normalized,
				'name' => $known[ $normalized ]['name'],
				'flag' => $known[ $normalized ]['flag'],
			);
		}
		return null;
	}

	/**
	 * Normalisiert Länderbezeichnungen und gängige Aliasse zu ISO-2 Codes.
	 *
	 * @param string $country
	 * @return string
	 */
	public static function normalize_country_code( $country ) {
		$c       = strtoupper( trim( (string) $country ) );
		$aliases = array(
			'DEUTSCHLAND'        => 'DE',
			'GERMANY'            => 'DE',
			'D'                  => 'DE',
			'ÖSTERREICH'         => 'AT',
			'OESTERREICH'        => 'AT',
			'AUSTRIA'            => 'AT',
			'A'                  => 'AT',
			'SCHWEIZ'            => 'CH',
			'SWITZERLAND'        => 'CH',
			'SUISSE'             => 'CH',
			'SVIZZERA'           => 'CH',
			'ITALIEN'            => 'IT',
			'ITALY'              => 'IT',
			'ITALIA'             => 'IT',
			'FRANKREICH'         => 'FR',
			'FRANCE'             => 'FR',
			'SPANIEN'            => 'ES',
			'SPAIN'              => 'ES',
			'ESPAÑA'             => 'ES',
			'NIEDERLANDE'        => 'NL',
			'NETHERLANDS'        => 'NL',
			'HOLLAND'            => 'NL',
			'POLEN'              => 'PL',
			'POLAND'             => 'PL',
			'POLSKA'             => 'PL',
			'GROSSBRITANNIEN'    => 'GB',
			'UNITED KINGDOM'     => 'GB',
			'UK'                 => 'GB',
			'USA'                => 'US',
			'VEREINIGTE STAATEN' => 'US',
			'UNITED STATES'      => 'US',
		);

		return $aliases[ $c ] ?? $c;
	}

	/**
	 * Erkennt die gewünschte Gastsprache.
	 * Wenn automatische Spracherkennung aktiv ist:
	 * Gäste aus den konfigurierten Ländern (Standard je nach Website-Sprache, z. B. DE, AT, CH)
	 * -> Website-Sprache (Hauptsprache), alle anderen Länder -> en_US (Zweitsprache).
	 *
	 * Die Hauptsprache ist bewusst nicht fest Deutsch: Eine spanische Website schickt Spanisch
	 * an ihre Hauptsprachen-Länder und Englisch an alle übrigen Gäste.
	 *
	 * @param object|string $reservation_or_country
	 * @return string Website-Sprache (siehe Sodastma_I18n::base_locale()) oder 'en_US'.
	 */
	public static function determine_locale( $reservation_or_country ) {
		$base_locale = Sodastma_I18n::base_locale();

		$auto_lang = '1' === get_option( 'sodastma_email_auto_language', '1' );
		if ( ! $auto_lang ) {
			return $base_locale;
		}

		$country = '';
		if ( is_object( $reservation_or_country ) ) {
			$country = strtoupper( trim( (string) ( $reservation_or_country->guest_country ?? '' ) ) );
		} elseif ( is_string( $reservation_or_country ) ) {
			$country = strtoupper( trim( $reservation_or_country ) );
		}

		if ( empty( $country ) ) {
			return $base_locale;
		}

		$primary_countries = self::get_primary_countries();
		$normalized        = self::normalize_country_code( $country );

		if ( in_array( $normalized, $primary_countries, true ) || in_array( $country, $primary_countries, true ) ) {
			return $base_locale;
		}

		// Ist Englisch bereits die Hauptsprache, gibt es keine sinnvolle Zweitsprache.
		return 'en_US' === $base_locale ? $base_locale : 'en_US';
	}

	/**
	 * Erkennt, ob ein Vorlagentext HTML ist -- dieselbe Regel, nach der send() das Mailformat wählt.
	 *
	 * @param string $text Vorlagentext.
	 * @return bool
	 */
	public static function looks_like_html( $text ) {
		$text = (string) $text;
		return false !== stripos( $text, '<html' ) || false !== stripos( $text, '<!DOCTYPE' ) || false !== stripos( $text, '<table' ) || false !== stripos( $text, '<p>' );
	}

	/**
	 * Werden Platzhalterwerte in HTML eingesetzt (und müssen deshalb als Text escaped werden)?
	 *
	 * Gastdaten sind beim Erfassen bereinigt, aber das ist keine Escape-Stufe: `&`, `"` oder `<3` im
	 * Namen sind gültiger Text und gehören in einem HTML-Body als Entity eingesetzt. Im Betreff und
	 * in Nur-Text-Mails dagegen NICHT -- dort würde `Tom &amp; Jerry` buchstäblich erscheinen.
	 *
	 * Reihenfolge: Betreff nie; sonst der ausdrückliche Wert `is_html` aus dem Kontext; fehlt er
	 * (ältere/zusätzliche Aufrufer), entscheidet der Vorlagentext selbst.
	 *
	 * @param string $text    Vorlagentext, in den eingesetzt wird.
	 * @param array  $context Kontext von replace_placeholders().
	 * @return bool
	 */
	private static function placeholders_are_html( $text, $context ) {
		if ( ! empty( $context['is_subject'] ) ) {
			return false;
		}
		if ( array_key_exists( 'is_html', $context ) ) {
			return (bool) $context['is_html'];
		}
		return self::looks_like_html( $text );
	}

	/**
	 * Ersetzt Platzhalter in einem Text/HTML anhand der Reservierungsdaten.
	 *
	 * @param string $text
	 * @param object $reservation
	 * @param array $context
	 * @return string
	 */
	public static function replace_placeholders( $text, $reservation, $context = array() ) {
		if ( empty( $text ) ) {
			return '';
		}

		$locale = $context['locale'] ?? self::determine_locale( $reservation );

		// Die Platzhalter enthalten übersetzte Begriffe (Status, Länder, Ja/Nein). Damit __()
		// die Sprache des Gastes liefert statt der Oberflächensprache des Admins, wird der
		// Aufbau in der Zielsprache ausgeführt -- with_locale() setzt sie danach zurück und
		// kommt auch ohne installiertes Core-Sprachpaket aus.
		return Sodastma_I18n::with_locale(
			$locale,
			function () use ( $text, $reservation, $context, $locale ) {
				return self::build_placeholders( $text, $reservation, $context, $locale );
			}
		);
	}

	/**
	 * Setzt die Platzhalter ein. Erwartet, dass die Ziel-Locale bereits aktiv ist -- siehe
	 * replace_placeholders(), das diese Methode klammert.
	 *
	 * @param string $text
	 * @param object $reservation
	 * @param array  $context
	 * @param string $locale
	 * @return string
	 */
	private static function build_placeholders( $text, $reservation, $context, $locale ) {
		$invoice = null;
		if ( ! empty( $context['invoice'] ) && is_object( $context['invoice'] ) ) {
			$invoice = $context['invoice'];
		} elseif ( ! empty( $context['invoice_id'] ) && class_exists( 'Sodastma_Invoice' ) ) {
			$invoice = Sodastma_Invoice::find( (int) $context['invoice_id'] );
		}

		// Datumsformatierung (bevorzugt aus der Rechnung, insb. bei Split-Rechnungen)
		$arrival_src   = ( $invoice && ! empty( $invoice->arrival ) ) ? $invoice->arrival : ( $reservation->arrival ?? '' );
		$departure_src = ( $invoice && ! empty( $invoice->departure ) ) ? $invoice->departure : ( $reservation->departure ?? '' );
		$arrival_ts    = ! empty( $arrival_src ) ? strtotime( $arrival_src ) : time();
		$departure_ts  = ! empty( $departure_src ) ? strtotime( $departure_src ) : time();
		// translators: Datumsformat fuer Gaeste-E-Mails, PHP-date()-Syntax (z. B. d.m.Y oder m/d/Y).
		$date_format   = _x( 'd.m.Y', 'Datumsformat in E-Mails', 'sodala-stay-manager' );
		$arrival_str   = wp_date( $date_format, $arrival_ts );
		$departure_str = wp_date( $date_format, $departure_ts );

		// Nächte
		$nights = ( $arrival_src && $departure_src )
			? (int) ( ( new DateTime( substr( $departure_src, 0, 10 ) ) )->diff( new DateTime( substr( $arrival_src, 0, 10 ) ) )->days )
			: (int) ( ( new DateTime( substr( $reservation->departure ?? 'today', 0, 10 ) ) )->diff( new DateTime( substr( $reservation->arrival ?? 'today', 0, 10 ) ) )->days );

		// Ressource Titel (ggf. übersetzt)
		$resource_title = $reservation->resource_title ?? '';
		if ( ! empty( $reservation->resource_id ) ) {
			$res_obj = Sodastma_Resource::find( $reservation->resource_id );
			if ( $res_obj ) {
				$resource_title = $res_obj->title;
			}
			$resource_title = Sodastma_Translation::get( 'resource', $reservation->resource_id, 'title', $locale, $resource_title );
		}

		// Einheit
		$unit_label = '';
		if ( ! empty( $reservation->unit_id ) ) {
			global $wpdb;
			$unit_label = (string) $wpdb->get_var(
				$wpdb->prepare( "SELECT label FROM {$wpdb->prefix}sodastma_resource_units WHERE id = %d", (int) $reservation->unit_id )
			);
		}

		// Beträge (bei Split-Rechnungen Betrag der jeweiligen Person)
		if ( $invoice && ! empty( $invoice->total_amount ) ) {
			$total_price = (float) $invoice->total_amount;
			$paid_amount = ( ! empty( $invoice->split_count ) && (int) $invoice->split_count > 1 ) ? 0.0 : (float) ( $reservation->paid_amount ?? 0 );
			$due_amount  = max( 0, $total_price - $paid_amount );
		} else {
			$total_price = (float) ( $reservation->total_price ?? 0 );
			$paid_amount = (float) ( $reservation->paid_amount ?? 0 );
			$due_amount  = max( 0, $total_price - $paid_amount );
		}

		$price_str = Sodastma_Ajax::format_price( $total_price );
		$paid_str  = Sodastma_Ajax::format_price( $paid_amount );
		$due_str   = Sodastma_Ajax::format_price( $due_amount );

		// Rechnungsnummer & Rechnungs-Fälligkeit
		$invoice_number   = '';
		$invoice_due_date = '';
		if ( $invoice && ! empty( $invoice->invoice_number ) ) {
			$invoice_number   = $invoice->invoice_number;
			$invoice_due_date = $invoice->due_date ?? '';
		} elseif ( ! empty( $reservation->id ) && class_exists( 'Sodastma_Invoice' ) ) {
			$invoices = array_reverse( Sodastma_Invoice::for_reservation( $reservation->id ) );
			foreach ( $invoices as $inv ) {
				if ( ! empty( $inv->invoice_number ) && empty( $invoice_number ) ) {
					$invoice_number = $inv->invoice_number;
				}
				if ( ! empty( $inv->due_date ) && empty( $invoice_due_date ) ) {
					$invoice_due_date = $inv->due_date;
				}
				if ( $invoice_number && $invoice_due_date ) {
					break;
				}
			}
		}

		// [duedate]: Fälligkeitsdatum der Rechnung, oder fallback Buchungsdatum + Zahlungsziel
		if ( ! empty( $invoice_due_date ) ) {
			$duedate_str = wp_date( $date_format, strtotime( $invoice_due_date ) );
		} else {
			$due_days    = (int) get_option( 'sodastma_invoice_due_days', 14 );
			$base_ts     = ! empty( $reservation->created_at ) ? strtotime( $reservation->created_at ) : current_time( 'timestamp' );
			$duedate_str = wp_date( $date_format, strtotime( "+{$due_days} days", $base_ts ) );
		}

		// [balance_duedate]: Restzahlung fällig X Tage vor Anreise
		$balance_due_days    = (int) get_option( 'sodastma_invoice_balance_due_days', 4 );
		$balance_duedate_str = $arrival_ts ? wp_date( $date_format, strtotime( "-{$balance_due_days} days", $arrival_ts ) ) : '';

		// Gast-Daten (bevorzugt aus der Rechnung bzw. dem jeweiligen Erwachsenen)
		$guest_name   = ( $invoice && ! empty( $invoice->guest_name ) ) ? $invoice->guest_name : ( $reservation->guest_name ?? '' );
		$guest_email  = ( $invoice && ! empty( $invoice->guest_email ) ) ? $invoice->guest_email : ( $reservation->guest_email ?? '' );
		$guest_street = ( $invoice && ! empty( $invoice->guest_street ) ) ? $invoice->guest_street : ( $reservation->guest_street ?? '' );
		$guest_zip    = ( $invoice && ! empty( $invoice->guest_zip ) ) ? $invoice->guest_zip : ( $reservation->guest_zip ?? '' );
		$guest_city   = ( $invoice && ! empty( $invoice->guest_city ) ) ? $invoice->guest_city : ( $reservation->guest_city ?? '' );
		$guest_cntry  = ( $invoice && ! empty( $invoice->guest_country ) ) ? $invoice->guest_country : ( $reservation->guest_country ?? '' );

		// Land
		$country_code = strtoupper( (string) $guest_cntry );
		$country_name = $country_code;
		$countries_map = array(
			'DE' => __( 'Deutschland', 'sodala-stay-manager' ),
			'AT' => __( 'Österreich', 'sodala-stay-manager' ),
			'CH' => __( 'Schweiz', 'sodala-stay-manager' ),
			'NL' => __( 'Niederlande', 'sodala-stay-manager' ),
			'BE' => __( 'Belgien', 'sodala-stay-manager' ),
			'FR' => __( 'Frankreich', 'sodala-stay-manager' ),
			'IT' => __( 'Italien', 'sodala-stay-manager' ),
			'GB' => __( 'Großbritannien', 'sodala-stay-manager' ),
			'US' => __( 'USA', 'sodala-stay-manager' ),
		);
		if ( isset( $countries_map[ $country_code ] ) ) {
			$country_name = $countries_map[ $country_code ];
		}

		// Admin-Nachricht
		$admin_msg = $context['adminmessage'] ?? '';

		$is_split_invoice = ( $invoice && ! empty( $invoice->split_count ) && (int) $invoice->split_count >= 2 );
		$adults_count     = $is_split_invoice ? 1 : ( $reservation->adults ?? 1 );
		$children_count   = $is_split_invoice ? 0 : ( $reservation->children ?? 0 );
		$persons_count    = $is_split_invoice ? 1 : ( (int) $adults_count + (int) $children_count );

		// Einzahl / Mehrzahl für [adults_text] und [children_text] -- _n() statt fester Paare,
		// damit auch Sprachen mit abweichenden Pluralregeln (z. B. Polnisch) korrekt sind.
		/* translators: %d: Anzahl Erwachsene */
		$adults_text   = sprintf( _n( '%d Erwachsener', '%d Erwachsene', (int) $adults_count, 'sodala-stay-manager' ), (int) $adults_count );
		/* translators: %d: Anzahl Kinder */
		$children_text = sprintf( _n( '%d Kind', '%d Kinder', (int) $children_count, 'sodala-stay-manager' ), (int) $children_count );

		// Vorname & Nachname aus thename/guest_name
		$first_name = '';
		$last_name  = '';
		if ( '' !== trim( (string) $guest_name ) ) {
			$clean_name = trim( (string) $guest_name );
			if ( false !== strpos( $clean_name, ',' ) ) {
				$comma_parts = explode( ',', $clean_name, 2 );
				$last_name   = trim( $comma_parts[0] );
				$first_name  = trim( $comma_parts[1] );
			} else {
				$name_parts = preg_split( '/\s+/u', $clean_name );
				$first_name = ! empty( $name_parts[0] ) ? rtrim( $name_parts[0], ',;:' ) : '';
				$last_name  = count( $name_parts ) > 1 ? implode( ' ', array_slice( $name_parts, 1 ) ) : $clean_name;
			}
		}

		// Status Label (mehrsprachig je nach Mail-Locale)
		$raw_status   = $reservation->status ?? '';
		$status_map   = array(
			'pending'   => __( 'Ausstehend', 'sodala-stay-manager' ),
			'approved'  => __( 'Angenommen', 'sodala-stay-manager' ),
			'rejected'  => __( 'Abgelehnt', 'sodala-stay-manager' ),
			'cancelled' => __( 'Entfernt', 'sodala-stay-manager' ),
		);
		$status_label = $status_map[ $raw_status ] ?? $raw_status;

		$replacements = array(
			'[ID]'             => $reservation->id ?? '0',
			'[id]'             => $reservation->id ?? '0',
			'[res-id]'         => $reservation->id ?? '0',
			'[res_id]'         => $reservation->id ?? '0',
			'[thename]'        => $guest_name,
			'[thefirstname]'   => $first_name,
			'[firstname]'      => $first_name,
			'[first_name]'     => $first_name,
			'[vorname]'        => $first_name,
			'[thelastname]'    => $last_name,
			'[lastname]'       => $last_name,
			'[last_name]'      => $last_name,
			'[nachname]'       => $last_name,
			'[name]'           => $guest_name,
			'[email]'          => $guest_email,
			'[arrival]'        => $arrival_str,
			'[arrivaldate]'    => $arrival_str,
			'[date-from]'      => $arrival_str,
			'[departure]'      => $departure_str,
			'[departuredate]'  => $departure_str,
			'[date-to]'        => $departure_str,
			'[adults]'         => $adults_count,
			'[adults_text]'    => $adults_text,
			'[children]'       => $children_count,
			'[children_text]'  => $children_text,
			'[childs]'         => $children_count,
			'[persons]'        => $persons_count,
			'[nights]'         => $nights,
			'[days]'           => $nights,
			'[units]'          => $nights,
			'[times]'          => $nights,
			'[status]'         => $status_label,
			'[price]'           => $price_str,
			'[total]'           => $price_str,
			'[paid]'            => $paid_str,
			'[due]'             => $due_str,
			'[balance]'         => $due_str,
			'[duedate]'         => $duedate_str,
			'[due-date]'        => $duedate_str,
			'[due_date]'        => $duedate_str,
			'[balance_duedate]' => $balance_duedate_str,
			'[balance-duedate]' => $balance_duedate_str,
			'[resource]'       => $resource_title,
			'[rooms]'          => $resource_title,
			'[resource-space]' => $unit_label,
			'[unit]'           => $unit_label,
			'[street]'         => $guest_street,
			'[zip]'            => $guest_zip,
			'[city]'           => $guest_city,
			'[country]'        => $country_name,
			'[notes]'          => $reservation->notes ?? '',
			'[message]'        => $reservation->notes ?? '',
			'[editlink]'       => admin_url( 'admin.php?page=sodastma-reservation&id=' . ( $reservation->id ?? 0 ) ),
			'[invoicenumber]'  => $invoice_number,
			'[invoice-number]' => $invoice_number,
			'[site_name]'      => get_bloginfo( 'name' ),
			'[blogname]'       => get_bloginfo( 'name' ),
			'[date]'           => wp_date( $date_format ),
		);

		// In HTML-Bodies alle frei eingegebenen Textwerte als Text escapen (Gast, Anschrift, Notizen,
		// Ressource/Einheit, Website-Name, Rechnungsnummer). Datums-, Preis- und Zahlenwerte erzeugt das
		// System selbst und bleiben unverändert. esc_html() kodiert vorhandene Entities nicht doppelt.
		$escape = self::placeholders_are_html( $text, $context );
		if ( $escape ) {
			$text_keys = array(
				'[thename]', '[thefirstname]', '[firstname]', '[first_name]', '[vorname]',
				'[thelastname]', '[lastname]', '[last_name]', '[nachname]', '[name]', '[email]',
				'[resource]', '[rooms]', '[resource-space]', '[unit]',
				'[street]', '[zip]', '[city]', '[country]', '[notes]', '[message]',
				'[invoicenumber]', '[invoice-number]', '[site_name]', '[blogname]',
			);
			foreach ( $text_keys as $text_key ) {
				if ( isset( $replacements[ $text_key ] ) ) {
					$replacements[ $text_key ] = esc_html( (string) $replacements[ $text_key ] );
				}
			}
		}

		if ( empty( $context['keep_adminmessage'] ) ) {
			if ( ! empty( $context['is_subject'] ) ) {
				// Im Betreff niemals HTML einfügen und niemals automatisch voranstellen
				if ( '' !== trim( (string) $admin_msg ) && false !== strpos( $text, '[adminmessage]' ) ) {
					$replacements['[adminmessage]'] = trim( wp_strip_all_tags( (string) $admin_msg ) );
				} else {
					$replacements['[adminmessage]'] = '';
				}
			} elseif ( '' !== trim( (string) $admin_msg ) ) {
				$admin_msg_formatted = $admin_msg;
				if ( ! preg_match( '/<[a-z][\s\S]*>/i', (string) $admin_msg ) ) {
					$admin_msg_formatted = nl2br( esc_html( (string) $admin_msg ) );
				}
				if ( false !== strpos( $text, '[adminmessage]' ) ) {
					$replacements['[adminmessage]'] = $admin_msg_formatted;
				} else {
					// Falls [adminmessage] nicht in der Vorlage enthalten ist, nach dem ersten Absatz einfügen
					if ( preg_match( '/<\/p>/i', $text ) ) {
						$text = preg_replace( '/<\/p>/i', "</p>\n<p>" . addcslashes( $admin_msg_formatted, '\\$' ) . '</p>', $text, 1 );
					} else {
						$text = '<p>' . $admin_msg_formatted . "</p>\n" . $text;
					}
				}
			} else {
				// Wenn keine Nachricht eingegeben wurde, [adminmessage] und umgebenden <p>-Tag entfernen
				$text = preg_replace( '#<p>\s*\[adminmessage\]\s*<\/p>#i', '', $text );
				$replacements['[adminmessage]'] = '';
			}
		}

		// Erst die statischen Mappings ersetzen
		$text = str_replace( array_keys( $replacements ), array_values( $replacements ), $text );

		// Custom Fields ermitteln
		$custom_values = array();
		if ( isset( $context['custom'] ) && is_array( $context['custom'] ) ) {
			$custom_values = $context['custom'];
		} elseif ( ! empty( $reservation->id ) ) {
			$raw_cv = Sodastma_Custom_Field::values_for_reservation( $reservation->id );
			foreach ( $raw_cv as $cv ) {
				$custom_values[ (int) $cv->field_id ] = $cv->value;
			}
		}

		// Zusatzfeld-Werte stammen vom Gast (Textfelder) bzw. vom Betreiber (Labels): im HTML-Body
		// als Text escapen, sonst unverändert. Dieselbe Entscheidung wie für die Tabelle oben.
		$esc = static function ( $value ) use ( $escape ) {
			return $escape ? esc_html( (string) $value ) : (string) $value;
		};

		// [custom id="X"] ersetzen
		$text = preg_replace_callback(
			'/\[custom\s+id=["\']?(\d+)["\']?\]/i',
			function ( $m ) use ( $custom_values, $locale, $esc ) {
				$fid = (int) $m[1];
				$val = $custom_values[ $fid ] ?? '';
				$field = Sodastma_Custom_Field::find( $fid );
				if ( ! $field ) {
					return $esc( $val );
				}

				if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $field->field_type ) {
					if ( '1' === (string) $val || true === $val ) {
						return __( 'Ja', 'sodala-stay-manager' );
					}
					return __( 'Nein', 'sodala-stay-manager' );
				}

				if ( Sodastma_Custom_Field::TYPE_SELECT === $field->field_type ) {
					$options = Sodastma_Custom_Field::options_for( $fid );
					foreach ( $options as $opt ) {
						if ( $opt->value === $val ) {
							return $esc( Sodastma_Translation::get( 'custom_field_option', $opt->id, 'label', $locale, $opt->label ) );
						}
					}
				}

				return $esc( $val );
			},
			$text
		);

		// [custom_text id="X"] ersetzen (für Checkboxen: Feldbezeichnung/Text nur wenn angehakt, sonst leer)
		$text = preg_replace_callback(
			'/\[custom_text\s+id=["\']?(\d+)["\']?\]/i',
			function ( $m ) use ( $custom_values, $locale, $esc ) {
				$fid = (int) $m[1];
				$val = $custom_values[ $fid ] ?? '';
				$field = Sodastma_Custom_Field::find( $fid );
				if ( ! $field ) {
					return '';
				}

				// Wenn Checkbox nicht gewählt ist, leerer Text
				if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $field->field_type ) {
					if ( '1' !== (string) $val && true !== $val ) {
						return '';
					}
					return $esc( Sodastma_Translation::get( 'custom_field', $fid, 'label', $locale, $field->label ) );
				}

				// Bei Text- oder Select-Feldern: Falls nicht leer, den Wert bzw. Option-Label ausgeben
				if ( '' === $val || null === $val ) {
					return '';
				}

				if ( Sodastma_Custom_Field::TYPE_SELECT === $field->field_type ) {
					$options = Sodastma_Custom_Field::options_for( $fid );
					foreach ( $options as $opt ) {
						if ( $opt->value === $val ) {
							return $esc( Sodastma_Translation::get( 'custom_field_option', $opt->id, 'label', $locale, $opt->label ) );
						}
					}
				}

				return $esc( $val );
			},
			$text
		);

		// [customs] Gesamtübersicht ersetzen
		if ( false !== strpos( $text, '[customs]' ) ) {
			$customs_summary = array();
			$all_fields = Sodastma_Custom_Field::all();
			foreach ( $all_fields as $cf ) {
				$val = $custom_values[ $cf->id ] ?? '';
				if ( '' === $val || null === $val ) {
					continue;
				}
				if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $cf->field_type && '1' !== (string) $val ) {
					continue;
				}
				$label    = Sodastma_Translation::get( 'custom_field', $cf->id, 'label', $locale, $cf->label );
				$val_text = $val;
				if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $cf->field_type ) {
					$val_text = __( 'Ja', 'sodala-stay-manager' );
				}
				$customs_summary[] = '<strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $val_text );
			}
			$customs_html = ! empty( $customs_summary ) ? implode( '<br>', $customs_summary ) : '';
			$text = str_replace( '[customs]', $customs_html, $text );
		}

		/**
		 * Erweiterungspunkt für zusätzliche Platzhalter (z. B. [portal_link] im Pro-Addon). Der
		 * Aufrufer von send() kann dafür Werte über $extra_args['context'] mitgeben.
		 *
		 * @param string $text        Text mit bereits ersetzten Standard-Platzhaltern.
		 * @param object $reservation Reservierung.
		 * @param array  $context     Kontext (locale, is_html, is_subject, … plus $extra_args['context']).
		 * @param string $locale      Ziel-Sprache.
		 */
		return (string) apply_filters( 'sodastma_email_replace_text', $text, $reservation, $context, $locale );
	}

	/**
	 * Prüft eine Vorlage auf syntaktische Gültigkeit, HTML-Tags und verwendete Variablen.
	 *
	 * @param string $subject
	 * @param string $body
	 * @param bool $is_html
	 * @return array
	 */
	public static function validate_template( $subject, $body, $is_html = true ) {
		$errors   = array();
		$warnings = array();

		if ( '' === trim( (string) $subject ) ) {
			$errors[] = __( 'Der Betreff darf nicht leer sein.', 'sodala-stay-manager' );
		}

		if ( '' === trim( (string) $body ) ) {
			$errors[] = __( 'Der E-Mail-Inhalt darf nicht leer sein.', 'sodala-stay-manager' );
		}

		// HTML-Validierung
		if ( $is_html && ! empty( $body ) ) {
			$tags_to_check = array( 'table', 'tr', 'td', 'div', 'p', 'h1', 'h2', 'h3', 'html', 'body' );
			foreach ( $tags_to_check as $tag ) {
				preg_match_all( '/<' . $tag . '(\s+[^>]*)?>/i', $body, $opened );
				preg_match_all( '/<\/' . $tag . '>/i', $body, $closed );
				$num_open  = count( $opened[0] );
				$num_close = count( $closed[0] );
				if ( $num_open !== $num_close ) {
					$warnings[] = sprintf(
						/* translators: 1: Tag name, 2: Open count, 3: Close count */
						__( 'Ungleiche Anzahl an <%1$s>-Tags: %2$d geöffnet, %3$d geschlossen.', 'sodala-stay-manager' ),
						$tag,
						$num_open,
						$num_close
					);
				}
			}
		}

		// Platzhalter-Erkennung
		preg_match_all( '/\[([a-zA-Z0-9_\-\s="]+)\]/', $subject . ' ' . $body, $tag_matches );
		$used_tags = ! empty( $tag_matches[0] ) ? array_unique( $tag_matches[0] ) : array();

		return array(
			'valid'        => empty( $errors ),
			'errors'       => $errors,
			'warnings'     => $warnings,
			'placeholders' => $used_tags,
		);
	}

	/**
	 * Beispieldaten für die Vorschau.
	 *
	 * @return object
	 */
	public static function get_preview_data() {
		return (object) array(
			'id'             => 1042,
			'resource_id'    => 1,
			'unit_id'        => 1,
			'status'         => 'approved',
			'guest_name'     => 'Max Mustermann',
			'guest_email'    => 'max.mustermann@example.com',
			'guest_street'   => 'Musterstraße 12',
			'guest_zip'      => '87730',
			'guest_city'     => 'Bad Grönenbach',
			'guest_country'  => 'DE',
			'adults'         => 2,
			'children'       => 1,
			'arrival'        => gmdate( 'Y-m-d 15:00:00', strtotime( '+14 days' ) ),
			'departure'      => gmdate( 'Y-m-d 11:00:00', strtotime( '+21 days' ) ),
			'total_price'    => 560.00,
			'paid_amount'    => 100.00,
			'resource_title' => 'Ferienwohnung Seeblick',
			'notes'          => 'Wir reisen mit dem PKW an und freuen uns auf den Urlaub.',
		);
	}

	/**
	 * Rendert die Vorschau für ein bestimmtes Template.
	 *
	 * @param string $type
	 * @param string $subject
	 * @param string $body
	 * @param string $locale
	 * @param bool $is_html
	 * @return array
	 */
	public static function render_preview( $type, $subject, $body, $locale = '', $is_html = true ) {
		if ( '' === $locale ) {
			$locale = Sodastma_I18n::base_locale();
		}

		// Auch die Beispiel-Adminnachricht unten soll in der Vorschausprache erscheinen, nicht in
		// der Oberflächensprache des Admins. Deshalb die ganze Vorschau in der Zielsprache
		// aufbauen; replace_placeholders() übernimmt die dann bereits aktive Locale unverändert.
		return Sodastma_I18n::with_locale( $locale, function () use ( $type, $subject, $body, $locale, $is_html ) {
		$mock = self::get_preview_data();

		$mock_custom = array(
			1  => '1',
			18 => 'Kinderbett',
			19 => 'Bettwäsche vorhanden',
		);
		$all_fields = Sodastma_Custom_Field::all();
		foreach ( $all_fields as $cf ) {
			if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $cf->field_type ) {
				$mock_custom[ (int) $cf->id ] = '1';
			} elseif ( Sodastma_Custom_Field::TYPE_SELECT === $cf->field_type ) {
				$opts = Sodastma_Custom_Field::options_for( $cf->id );
				$mock_custom[ (int) $cf->id ] = ! empty( $opts[0]->value ) ? $opts[0]->value : '';
			} else {
				$mock_custom[ (int) $cf->id ] = $cf->label;
			}
		}

		$context = array(
			'locale'       => $locale,
			'adminmessage' => __( 'Wir freuen uns auf Ihre Anreise! Bei Rückfragen rufen Sie uns gerne an.', 'sodala-stay-manager' ),
			'custom'       => $mock_custom,
			'is_html'      => (bool) $is_html || self::looks_like_html( $body ),
		);

		$sub_context      = array_merge( $context, array( 'is_subject' => true ) );
		$rendered_subject = self::replace_placeholders( $subject, $mock, $sub_context );
		$rendered_subject = trim( wp_strip_all_tags( $rendered_subject ) );
		$rendered_body    = self::replace_placeholders( $body, $mock, $context );

		return array(
			'subject' => $rendered_subject,
			'body'    => $rendered_body,
			'is_html' => (bool) $is_html,
			'locale'  => $locale,
		);
		} );
	}

	/**
	 * Sendet eine Benachrichtigung für einen Typ und eine Reservierung.
	 *
	 * @param string $type
	 * @param object|int $reservation
	 * @param array $extra_args
	 * @return bool True bei Erfolg.
	 */
	public static function send( $type, $reservation, $extra_args = array() ) {
		if ( ! self::is_notifications_enabled() ) {
			return false;
		}

		if ( is_numeric( $reservation ) ) {
			$reservation = Sodastma_Reservation::find( (int) $reservation );
		}
		if ( ! $reservation ) {
			return false;
		}

		$tpl = self::get_template( $type );

		// Prüfen, ob dieser Typ aktiv ist (bei automatischen Benachrichtigungen)
		$force = ! empty( $extra_args['force'] );
		if ( ! $force && empty( $tpl['enabled'] ) ) {
			return false;
		}

		// Falls eine Rechnung übergeben wurde (oder für guest_invoice / invoice-Vorlagen automatisch ermittelt wird):
		// Sodastma_Invoice existiert nur mit aktivem Sodala Stay Manager Pro -- ohne Addon bleibt
		// $invoice durchgehend null, Rechnungsbezug fällt einfach weg (siehe Projekthandbuch.md,
		// Entscheidungslog "SSM Core/Addon-Split", Schritt 5).
		$invoice = null;
		if ( ! empty( $extra_args['invoice'] ) && is_object( $extra_args['invoice'] ) ) {
			$invoice = $extra_args['invoice'];
		} elseif ( ! empty( $extra_args['invoice_id'] ) && class_exists( 'Sodastma_Invoice' ) ) {
			$invoice = Sodastma_Invoice::find( (int) $extra_args['invoice_id'] );
		} elseif ( class_exists( 'Sodastma_Invoice' ) && ( self::TYPE_GUEST_INVOICE === $type || ( ! empty( $tpl['category'] ) && 'invoice' === $tpl['category'] ) ) ) {
			if ( ! empty( $reservation->id ) ) {
				$invoices = Sodastma_Invoice::for_reservation( $reservation->id );
				foreach ( array_reverse( $invoices ) as $inv ) {
					if ( Sodastma_Invoice::STATUS_ISSUED === $inv->status || ! empty( $inv->invoice_number ) ) {
						$invoice = $inv;
						break;
					}
				}
			}
		}

		// Sprache bestimmen (bevorzugt Land des Gastes)
		$default_locale = ( $invoice && ! empty( $invoice->guest_country ) )
			? self::determine_locale( $invoice->guest_country )
			: self::determine_locale( $reservation );
		$locale = $extra_args['locale'] ?? $default_locale;

		// Betreff & Body wählen: Die Zweitsprachen-Fassung greift nur, wenn der Gast nicht die
		// Website-Sprache bekommt und beide Felder gepflegt sind. Sonst gilt die Basisfassung --
		// und damit auch die Website-Sprache, nicht pauschal Deutsch.
		$base_locale = Sodastma_I18n::base_locale();
		if ( $locale !== $base_locale && ! empty( $tpl['subject_en'] ) && ! empty( $tpl['body_en'] ) ) {
			$subject_tpl = $tpl['subject_en'];
			$body_tpl    = $tpl['body_en'];
		} else {
			$subject_tpl = $tpl['subject'];
			$body_tpl    = $tpl['body'];
			$locale      = $base_locale;
		}

		// Falls der Aufrufer Betreff oder Inhalt überschreibt (z.B. manuelles Formular im Admin)
		if ( ! empty( $extra_args['subject'] ) ) {
			$subject_tpl = $extra_args['subject'];
		}
		if ( ! empty( $extra_args['body'] ) ) {
			$body_tpl = $extra_args['body'];
		}

		// Mailformat VOR dem Einsetzen festlegen (gleiche Regel wie unten für die Header): Es steuert,
		// ob Gastdaten als HTML-Text escaped werden. Entschieden wird am Vorlagentext, nicht am
		// fertigen Body -- sonst könnte ein Gastname mit "<p>" das Format kippen.
		$render_as_html = isset( $extra_args['is_html'] ) ? (bool) $extra_args['is_html'] : (bool) $tpl['is_html'];
		if ( ! $render_as_html && self::looks_like_html( $body_tpl ) ) {
			$render_as_html = true;
		}

		$context = array(
			'locale'       => $locale,
			'adminmessage' => $extra_args['adminmessage'] ?? '',
			'invoice'      => $invoice,
			'is_html'      => $render_as_html,
		);
		if ( ! empty( $extra_args['context'] ) && is_array( $extra_args['context'] ) ) {
			$context = array_merge( $extra_args['context'], $context );
		}

		$sub_context = array_merge( $context, array( 'is_subject' => true ) );
		$subject     = self::replace_placeholders( $subject_tpl, $reservation, $sub_context );
		$subject     = trim( wp_strip_all_tags( $subject ) );
		$body        = self::replace_placeholders( $body_tpl, $reservation, $context );

		// Empfänger festlegen
		$types_meta     = self::get_types();
		$recipient_role = $types_meta[ $type ]['recipient'] ?? 'guest';

		if ( 'admin' === $recipient_role ) {
			$to = get_option( 'sodastma_email_admin_recipient' );
			if ( empty( $to ) ) {
				$to = get_option( 'admin_email' );
			}
		} elseif ( $invoice && ! empty( $invoice->guest_email ) ) {
			// Bei Split-Rechnungen an die hinterlegte E-Mail des jeweiligen Erwachsenen senden
			$to = $invoice->guest_email;
		} else {
			$to = $reservation->guest_email;
		}

		if ( ! empty( $extra_args['to'] ) ) {
			$to = $extra_args['to'];
		}

		if ( empty( $to ) || ! is_email( $to ) ) {
			return false;
		}

		// Headers
		$headers = array();
		$is_html = isset( $extra_args['is_html'] ) ? (bool) $extra_args['is_html'] : (bool) $tpl['is_html'];

		// Auto-Erkennung von HTML-Code im Inhalt
		if ( false !== stripos( $body, '<html' ) || false !== stripos( $body, '<!DOCTYPE' ) || false !== stripos( $body, '<table' ) || false !== stripos( $body, '<p>' ) ) {
			$is_html = true;
		}

		if ( $is_html ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		} else {
			$headers[] = 'Content-Type: text/plain; charset=UTF-8';
		}

		$sender_name = get_option( 'sodastma_email_sender_name' );
		$sender_addr = get_option( 'sodastma_email_sender_address' );

		if ( ! empty( $sender_name ) && ! empty( $sender_addr ) ) {
			$headers[] = 'From: ' . esc_attr( $sender_name ) . ' <' . sanitize_email( $sender_addr ) . '>';
		} elseif ( ! empty( $sender_addr ) ) {
			$headers[] = 'From: <' . sanitize_email( $sender_addr ) . '>';
		}

		// Bei Admin-Benachrichtigungen (z. B. Neue Reservierung) "Reply-To" auf den Gast setzen
		if ( 'admin' === $recipient_role && ! empty( $reservation->guest_email ) && is_email( $reservation->guest_email ) ) {
			$reply_email = sanitize_email( $reservation->guest_email );
			$reply_name  = ! empty( $reservation->guest_name )
				? trim( str_replace( array( "\r", "\n", '"' ), '', sanitize_text_field( $reservation->guest_name ) ) )
				: '';
			if ( '' !== $reply_name ) {
				$headers[] = 'Reply-To: ' . $reply_name . ' <' . $reply_email . '>';
			} else {
				$headers[] = 'Reply-To: ' . $reply_email;
			}
		}

		// Anhänge (Rechnungs-PDF etc.)
		$attachments = array();
		if ( ! empty( $extra_args['attachments'] ) ) {
			$attachments = (array) $extra_args['attachments'];
		} elseif ( $invoice ) {
			$pdf_path = Sodastma_Invoice::pdf_file_path( $invoice );
			if ( $pdf_path && file_exists( $pdf_path ) ) {
				$attachments[] = $pdf_path;
			}
		}

		// E-Mail absenden
		$sent = (bool) wp_mail( $to, $subject, $body, $headers, $attachments );

		// Optional: Gesendete [adminmessage]-Antwort mit Zeitstempel oben in das Feld "Nachricht" schreiben
		if ( $sent && 'admin' !== $recipient_role && ! empty( $reservation->id ) && '1' === (string) get_option( 'sodastma_email_log_adminmessage_to_notes', '0' ) ) {
			$admin_msg = trim( (string) ( $extra_args['adminmessage'] ?? '' ) );
			if ( '' !== $admin_msg ) {
				$dt_format = trim( get_option( 'date_format', 'd.m.Y' ) . ' ' . get_option( 'time_format', 'H:i' ) );
				$timestamp = wp_date( '' !== $dt_format ? $dt_format : 'd.m.Y H:i' );
				$updated   = Sodastma_Reservation::prepend_note( (int) $reservation->id, '[' . $timestamp . '] ' . $admin_msg );
				if ( false !== $updated ) {
					$reservation->notes = $updated;
				}
			}
		}

		return $sent;
	}

	/**
	 * Hook: Wenn eine Reservierung erstellt wird.
	 *
	 * @param int $reservation_id
	 * @param array $data
	 */
	public static function on_reservation_created( $reservation_id, $data = array() ) {
		if ( ! self::is_notifications_enabled() ) {
			return;
		}

		$res = Sodastma_Reservation::find( $reservation_id );
		if ( ! $res ) {
			return;
		}

		// E-Mail an Admin
		self::send( self::TYPE_ADMIN_NEW_RESERVATION, $res );

		// E-Mail an Gast
		self::send( self::TYPE_GUEST_NEW_RESERVATION, $res );
	}

	/**
	 * Hook: Wenn sich der Status einer Reservierung ändert.
	 *
	 * @param int $reservation_id
	 * @param string $new_status
	 * @param string $old_status
	 */
	public static function on_reservation_status_changed( $reservation_id, $new_status, $old_status = '' ) {
		if ( ! self::is_notifications_enabled() ) {
			return;
		}

		if ( self::$suppress_status_email ) {
			return;
		}

		if ( $new_status === $old_status ) {
			return;
		}

		$res = Sodastma_Reservation::find( $reservation_id );
		if ( ! $res ) {
			return;
		}

		if ( Sodastma_Reservation::STATUS_APPROVED === $new_status ) {
			self::send( self::TYPE_GUEST_APPROVAL, $res );
		} elseif ( Sodastma_Reservation::STATUS_REJECTED === $new_status ) {
			self::send( self::TYPE_GUEST_REJECTION, $res );
		}
	}
}
