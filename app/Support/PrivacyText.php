<?php

namespace App\Support;

use App\Models\Form;

/**
 * The paragraph a site's privacy policy needs for one form, filled in from that form's real
 * settings (how long FormHaven keeps a copy, or none) and from config/legal.php (who runs it,
 * where messages are stored, who sends the emails, how long backup copies last). The site owner
 * is the controller; this text describes FormHaven as their processor.
 */
class PrivacyText
{
    public const LANGUAGES = ['en', 'nl', 'de', 'fr', 'es', 'it', 'pt', 'pl'];

    public const LANGUAGE_NAMES = [
        'en' => 'English',
        'nl' => 'Nederlands',
        'de' => 'Deutsch',
        'fr' => 'Français',
        'es' => 'Español',
        'it' => 'Italiano',
        'pt' => 'Português',
        'pl' => 'Polski',
    ];

    /** @return array{language: string, heading: string, paragraph: string, form_notice_html: string, facts: array<string, mixed>, note: string, generated_on: string} */
    public static function for(Form $form, string $language): array
    {
        if (! in_array($language, self::LANGUAGES, true)) {
            throw new \InvalidArgumentException('language must be one of: '.implode(', ', self::LANGUAGES).'.');
        }

        if (Mode::selfHosted()) {
            return self::selfHosted($form, $language);
        }

        $days = (int) $form->retention_days;
        $vars = [
            ':entity' => config('legal.entity'),
            ':country' => config("legal.country.{$language}"),
            ':provider' => config('legal.hosting.provider'),
            ':place' => config("legal.hosting.place.{$language}"),
            ':mailer' => config('legal.mailer'),
            ':url' => route('legal', 'subprocessors'),
            ':days' => $days,
            ':backup' => (int) config('legal.backup_days'),
        ];

        $text = self::TEXT[$language];
        $retention = $form->store_submissions
            ? $text[$days === 1 ? 'kept_one' : 'kept']
            : $text[$days === 1 ? 'none_one' : 'none'];

        return [
            'language' => $language,
            'heading' => $text['heading'],
            'paragraph' => strtr($text['paragraph'].' '.$retention.' '.$text['backup'].self::monitorSentence($form, $language).' '.$text['subprocessors'], $vars),
            'form_notice_html' => $text['notice'],
            'facts' => [
                'processor' => 'FormHaven, run by '.config('legal.entity'),
                'processor_country' => config('legal.country.en'),
                'stored_at' => config('legal.hosting.provider').', '.config('legal.hosting.place.en'),
                'emails_sent_by' => config('legal.mailer'),
                'formhaven_keeps_copy_days' => $form->store_submissions ? $days : 0,
                // A form that keeps nothing still holds a message whose email could not be delivered, for this long at most.
                'kept_if_undelivered_days' => $days,
                // Nightly checked copies of the database on the same server (the hosted backup job).
                'backup_copies_kept_days' => (int) config('legal.backup_days'),
                'dpa' => route('legal', 'dpa'),
                'subprocessors' => route('legal', 'subprocessors'),
                'delivery_reports_to' => DidMyFormSend::enabled($form) ? 'DidMyFormSend (didmyformsend.com)' : null,
            ],
            'note' => $text['note'],
            'generated_on' => now()->toDateString(),
        ];
    }

    /**
     * A self-hosted install: it names only what its own .env says (LEGAL_ENTITY, LEGAL_COUNTRY_*,
     * LEGAL_HOSTING_*, LEGAL_MAILER). With none set it says the site owner's own FormHaven install
     * stores the messages, and claims no company, country, transfer basis, backup or legal page.
     */
    private static function selfHosted(Form $form, string $language): array
    {
        $days = (int) $form->retention_days;
        $entity = trim((string) config('legal.entity'));
        $country = trim((string) config("legal.country.{$language}"));
        $provider = trim((string) config('legal.hosting.provider'));
        $place = trim((string) config("legal.hosting.place.{$language}"));
        $mailer = trim((string) config('legal.mailer'));
        $text = self::SELF_HOSTED_TEXT[$language];

        $parts = [$text['intro']];
        $parts[] = $entity !== ''
            ? strtr($text['operator'], [':entity' => $entity, ':in_country' => $country !== '' ? strtr($text['in_country'] ?? $text['in'], [':x' => $country]) : ''])
            : $text['own_install'];
        if ($provider !== '' || $place !== '') {
            $parts[] = strtr($text['storage'], [
                ':provider' => $provider !== '' ? strtr($text['of'], [':x' => $provider]) : '',
                ':place' => $place !== '' ? strtr($text['in'], [':x' => $place]) : '',
            ]);
        }
        if ($mailer !== '') {
            $parts[] = strtr($text['mailer'], [':mailer' => $mailer]);
        }
        $parts[] = $text['basis'];
        $parts[] = strtr($form->store_submissions ? self::TEXT[$language][$days === 1 ? 'kept_one' : 'kept'] : self::TEXT[$language][$days === 1 ? 'none_one' : 'none'], [':days' => $days]);
        if (DidMyFormSend::enabled($form)) {
            $parts[] = trim(self::monitorSentence($form, $language));
        }

        $storedAt = trim($provider.($provider !== '' && $place !== '' ? ', ' : '').$place);

        return [
            'language' => $language,
            'heading' => self::TEXT[$language]['heading'],
            'paragraph' => implode(' ', $parts),
            'form_notice_html' => self::TEXT[$language]['notice'],
            'facts' => [
                'processor' => $entity !== '' ? 'FormHaven, run by '.$entity : 'FormHaven, run by the site owner on their own install',
                'processor_country' => config('legal.country.en') ?: null,
                'stored_at' => $storedAt !== '' ? $storedAt : 'this FormHaven install',
                'emails_sent_by' => $mailer !== '' ? $mailer : null,
                'formhaven_keeps_copy_days' => $form->store_submissions ? $days : 0,
                'kept_if_undelivered_days' => $days,
                // Backups, a DPA and a subprocessor list depend on how the install is run: none is claimed.
                'backup_copies_kept_days' => null,
                'dpa' => null,
                'subprocessors' => null,
                'delivery_reports_to' => DidMyFormSend::enabled($form) ? 'DidMyFormSend (didmyformsend.com)' : null,
            ],
            'note' => self::TEXT[$language]['note'],
            'generated_on' => now()->toDateString(),
        ];
    }

    /**
     * " <sentence>" for a form with a DidMyFormSend key, else "". DidMyFormSend is named as run by
     * the operator only on the hosted service, where the operator config names who runs both; a
     * self-hosted install's operator does not run it, so there it is a separate service.
     */
    private static function monitorSentence(Form $form, string $language): string
    {
        if (! DidMyFormSend::enabled($form)) {
            return '';
        }

        $entity = trim((string) config('legal.entity'));
        $service = Mode::hosted() && $entity !== ''
            ? strtr(self::MONITOR[$language]['by'], [':entity' => $entity])
            : self::MONITOR[$language]['separate'];

        return ' '.strtr(self::MONITOR[$language]['sentence'], [':service' => $service]);
    }

    private const MONITOR = [
        'en' => [
            'sentence' => 'To check that these emails reach us, FormHaven tells DidMyFormSend, :service, after each message whether the emails about it went out, with the time, the name of the mail service and our own notification addresses in shortened and hashed form. Nothing you write in the form is sent to it.',
            'by' => 'a monitoring service also run by :entity',
            'separate' => 'a separate monitoring service',
        ],
        'nl' => [
            'sentence' => 'Om te controleren dat deze e-mails ons bereiken, laat FormHaven na elk bericht aan DidMyFormSend, :service, weten of de e-mails erover zijn verstuurd, met het tijdstip, de naam van de maildienst en onze eigen meldingsadressen in ingekorte en gehashte vorm. Niets wat je in het formulier schrijft wordt daarheen gestuurd.',
            'by' => 'een monitoringdienst die ook door :entity wordt beheerd',
            'separate' => 'een aparte monitoringdienst',
        ],
        'de' => [
            'sentence' => 'Um zu prüfen, ob diese E-Mails uns erreichen, teilt FormHaven nach jeder Nachricht DidMyFormSend, :service, mit, ob die E-Mails dazu versendet wurden, zusammen mit der Uhrzeit, dem Namen des Mail-Dienstes und unseren eigenen Benachrichtigungsadressen in gekürzter und gehashter Form. Nichts, was Sie in das Formular schreiben, wird dorthin übermittelt.',
            'by' => 'einem ebenfalls von :entity betriebenen Überwachungsdienst',
            'separate' => 'einem separaten Überwachungsdienst',
        ],
        'fr' => [
            'sentence' => 'Pour vérifier que ces e-mails nous parviennent, FormHaven indique à DidMyFormSend, :service, après chaque message si les e-mails correspondants ont été envoyés, avec l\'heure, le nom du service de messagerie et nos propres adresses de notification sous forme raccourcie et hachée. Rien de ce que vous écrivez dans le formulaire n\'y est envoyé.',
            'by' => 'un service de surveillance également exploité par :entity',
            'separate' => 'un service de surveillance distinct',
        ],
        'es' => [
            'sentence' => 'Para comprobar que estos correos electrónicos nos llegan, FormHaven informa a DidMyFormSend, :service, después de cada mensaje sobre si se enviaron los correos correspondientes, junto con la hora, el nombre del servicio de correo y nuestras propias direcciones de notificación de forma acortada y con hash. No se le envía nada de lo que escribe en el formulario.',
            'by' => 'un servicio de supervisión también operado por :entity',
            'separate' => 'un servicio de supervisión independiente',
        ],
        'it' => [
            'sentence' => 'Per verificare che queste email ci raggiungano, FormHaven comunica a DidMyFormSend, :service, dopo ogni messaggio se le relative email sono state inviate, insieme all\'orario, al nome del servizio di posta e ai nostri indirizzi di notifica in forma abbreviata e sottoposta ad hash. Nulla di ciò che scrivi nel modulo viene inviato a questo servizio.',
            'by' => 'un servizio di monitoraggio anch\'esso gestito da :entity',
            'separate' => 'un servizio di monitoraggio separato',
        ],
        'pt' => [
            'sentence' => 'Para verificar se estes e-mails chegam até nós, o FormHaven informa o DidMyFormSend, :service, após cada mensagem se os respetivos e-mails foram enviados, juntamente com a hora, o nome do serviço de correio eletrónico e os nossos próprios endereços de notificação em forma abreviada e com hash. Nada do que escreve no formulário é enviado para lá.',
            'by' => 'um serviço de monitorização também operado por :entity',
            'separate' => 'um serviço de monitorização separado',
        ],
        'pl' => [
            'sentence' => 'Aby sprawdzać, czy te wiadomości e-mail do nas docierają, FormHaven po każdej wiadomości informuje serwis DidMyFormSend, :service, czy dotyczące jej e-maile zostały wysłane, podając czas, nazwę usługi pocztowej oraz nasze własne adresy powiadomień w skróconej i zahaszowanej formie. Nic z tego, co wpisujesz w formularzu, nie jest tam wysyłane.',
            'by' => 'usługę monitorowania prowadzoną również przez :entity',
            'separate' => 'oddzielną usługę monitorowania',
        ],
    ];

    private const SELF_HOSTED_TEXT = [
        'en' => [
            'intro' => 'When you send us a message through the contact form on this website, we receive the details you enter (such as your name, email address and message) so we can answer you.',
            'operator' => 'The form is processed with FormHaven, run by :entity:in_country, which handles the messages on our behalf.',
            'own_install' => 'The form is processed with FormHaven, form software we run ourselves: our own installation stores the messages and sends them to us by email.',
            'storage' => 'The messages are stored on servers:provider:place.',
            'mailer' => 'The emails to us are sent through :mailer.',
            'of' => ' of :x',
            'in' => ' in :x',
            'basis' => 'We process these details to answer your enquiry and, where it concerns a possible order, to take steps before entering into a contract (Article 6(1)(b) GDPR); otherwise on the basis of our legitimate interest in answering messages (Article 6(1)(f) GDPR). We keep your message for as long as we need it to handle your enquiry.',
        ],
        'nl' => [
            'intro' => 'Als je ons een bericht stuurt via het contactformulier op deze website, ontvangen we de gegevens die je invult (zoals je naam, e-mailadres en bericht) zodat we je kunnen antwoorden.',
            'operator' => 'Het formulier wordt verwerkt met FormHaven, beheerd door :entity:in_country, dat de berichten namens ons verwerkt.',
            'own_install' => 'Het formulier wordt verwerkt met FormHaven, formuliersoftware die we zelf draaien: onze eigen installatie bewaart de berichten en stuurt ze ons per e-mail.',
            'storage' => 'De berichten worden bewaard op servers:provider:place.',
            'mailer' => 'De e-mails aan ons worden verstuurd via :mailer.',
            'of' => ' van :x',
            'in' => ' in :x',
            'basis' => 'We verwerken deze gegevens om je vraag te beantwoorden en, als het om een mogelijke opdracht gaat, om een overeenkomst voor te bereiden (artikel 6 lid 1 sub b AVG); in andere gevallen op basis van ons gerechtvaardigd belang om berichten te beantwoorden (artikel 6 lid 1 sub f AVG). We bewaren je bericht zolang we het nodig hebben om je vraag af te handelen.',
        ],
        'de' => [
            'intro' => 'Wenn Sie uns über das Kontaktformular auf dieser Website eine Nachricht senden, erhalten wir die von Ihnen eingegebenen Angaben (z. B. Name, E-Mail-Adresse und Nachricht), um Ihre Anfrage zu beantworten.',
            'operator' => 'Das Formular wird mit FormHaven verarbeitet, betrieben von :entity:in_country, das die Nachrichten in unserem Auftrag verarbeitet.',
            'own_install' => 'Das Formular wird mit FormHaven verarbeitet, einer Formularsoftware, die wir selbst betreiben: Unsere eigene Installation speichert die Nachrichten und sendet sie uns per E-Mail.',
            'storage' => 'Die Nachrichten werden auf Servern:provider:place gespeichert.',
            'mailer' => 'Die E-Mails an uns werden über :mailer versendet.',
            'of' => ' der :x',
            'in' => ' in :x',
            'basis' => 'Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO, soweit Ihre Anfrage auf einen Vertrag abzielt, sonst unser berechtigtes Interesse an der Beantwortung von Anfragen (Art. 6 Abs. 1 lit. f DSGVO). Wir speichern Ihre Nachricht, solange sie für die Bearbeitung nötig ist.',
        ],
        'fr' => [
            'intro' => 'Lorsque vous nous envoyez un message via le formulaire de contact de ce site web, nous recevons les informations que vous saisissez (telles que votre nom, votre adresse e-mail et votre message) afin de pouvoir vous répondre.',
            'operator' => 'Le formulaire est traité avec FormHaven, exploité par :entity:in_country, qui gère les messages pour notre compte.',
            'own_install' => 'Le formulaire est traité avec FormHaven, un logiciel de formulaire que nous hébergeons nous-mêmes : notre propre installation stocke les messages et nous les envoie par e-mail.',
            'storage' => 'Les messages sont stockés sur des serveurs:provider:place.',
            'mailer' => 'Les e-mails qui nous sont destinés sont envoyés via :mailer.',
            'of' => ' de :x',
            'in' => ' à :x',
            'in_country' => ' (:x)',
            'basis' => 'Nous traitons ces données pour répondre à votre demande et, lorsqu\'il s\'agit d\'une éventuelle commande, pour exécuter des mesures précontractuelles (article 6, paragraphe 1, point b), du RGPD) ; dans les autres cas, sur la base de notre intérêt légitime à répondre aux messages (article 6, paragraphe 1, point f), du RGPD). Nous conservons votre message aussi longtemps que nécessaire pour traiter votre demande.',
        ],
        'es' => [
            'intro' => 'Cuando nos envía un mensaje a través del formulario de contacto de este sitio web, recibimos los datos que introduce (como su nombre, dirección de correo electrónico y mensaje) para poder responderle.',
            'operator' => 'El formulario se procesa con FormHaven, operado por :entity:in_country, que gestiona los mensajes en nuestro nombre.',
            'own_install' => 'El formulario se procesa con FormHaven, un software de formularios que ejecutamos nosotros mismos: nuestra propia instalación almacena los mensajes y nos los envía por correo electrónico.',
            'storage' => 'Los mensajes se almacenan en servidores:provider:place.',
            'mailer' => 'Los correos electrónicos dirigidos a nosotros se envían a través de :mailer.',
            'of' => ' de :x',
            'in' => ' en :x',
            'in_country' => ' (:x)',
            'basis' => 'Tratamos estos datos para responder a su consulta y, cuando se trate de un posible pedido, para aplicar medidas precontractuales (artículo 6, apartado 1, letra b), del RGPD); en los demás casos, sobre la base de nuestro interés legítimo en responder a los mensajes (artículo 6, apartado 1, letra f), del RGPD). Conservamos su mensaje durante el tiempo necesario para atender su consulta.',
        ],
        'it' => [
            'intro' => 'Quando ci invii un messaggio tramite il modulo di contatto su questo sito web, riceviamo i dati che inserisci (come nome, indirizzo email e messaggio) per poterti rispondere.',
            'operator' => 'Il modulo viene elaborato con FormHaven, operato da :entity:in_country, che gestisce i messaggi per nostro conto.',
            'own_install' => 'Il modulo viene elaborato con FormHaven, un software per moduli che gestiamo direttamente: la nostra installazione conserva i messaggi e ce li invia via email.',
            'storage' => 'I messaggi sono conservati su server:provider:place.',
            'mailer' => 'Le email a noi indirizzate sono inviate tramite :mailer.',
            'of' => ' di :x',
            'in' => ' a :x',
            'in_country' => ' (:x)',
            'basis' => 'Trattiamo questi dati per rispondere alla tua richiesta e, qualora riguardi un possibile ordine, per adottare misure precontrattuali (articolo 6, paragrafo 1, lettera b), del GDPR); negli altri casi sulla base del nostro legittimo interesse a rispondere ai messaggi (articolo 6, paragrafo 1, lettera f), del GDPR). Conserviamo il tuo messaggio per il tempo necessario a gestire la tua richiesta.',
        ],
        'pt' => [
            'intro' => 'Quando nos envia uma mensagem através do formulário de contacto neste website, recebemos os dados que introduz (como o seu nome, endereço de e-mail e mensagem) para lhe podermos responder.',
            'operator' => 'O formulário é processado com o FormHaven, operado por :entity:in_country, que trata as mensagens em nosso nome.',
            'own_install' => 'O formulário é processado com o FormHaven, software de formulários que executamos nós próprios: a nossa própria instalação armazena as mensagens e envia-nos por e-mail.',
            'storage' => 'As mensagens são armazenadas em servidores:provider:place.',
            'mailer' => 'Os e-mails para nós são enviados através da :mailer.',
            'of' => ' da :x',
            'in' => ' em :x',
            'in_country' => ' (:x)',
            'basis' => 'Tratamos estes dados para responder ao seu pedido e, quando diga respeito a uma eventual encomenda, para diligências pré-contratuais (artigo 6.º, n.º 1, alínea b), do RGPD); nos restantes casos, com base no nosso interesse legítimo em responder a mensagens (artigo 6.º, n.º 1, alínea f), do RGPD). Conservamos a sua mensagem durante o tempo necessário para tratar o seu pedido.',
        ],
        'pl' => [
            'intro' => 'Gdy wysyłasz do nas wiadomość za pośrednictwem formularza kontaktowego na tej stronie internetowej, otrzymujemy podane przez Ciebie dane (takie jak imię i nazwisko, adres e-mail oraz treść wiadomości), aby móc Ci odpowiedzieć.',
            'operator' => 'Formularz jest obsługiwany za pomocą oprogramowania FormHaven, prowadzonego przez :entity:in_country, które przetwarza wiadomości w naszym imieniu.',
            'own_install' => 'Formularz jest obsługiwany za pomocą oprogramowania FormHaven, które uruchamiamy samodzielnie: nasza własna instalacja przechowuje wiadomości i wysyła je do nas pocztą elektroniczną.',
            'storage' => 'Wiadomości są przechowywane na serwerach:provider:place.',
            'mailer' => 'Wiadomości e-mail do nas są wysyłane za pośrednictwem :mailer.',
            'of' => ' :x',
            'in' => ' w :x',
            'in_country' => ' (:x)',
            'basis' => 'Przetwarzamy te dane, aby odpowiedzieć na Twoje zapytanie, a w przypadku ewentualnego zamówienia w celu podjęcia działań przed zawarciem umowy (art. 6 ust. 1 lit. b RODO); w pozostałych przypadkach na podstawie naszego prawnie uzasadnionego interesu polegającego na udzielaniu odpowiedzi na wiadomości (art. 6 ust. 1 lit. f RODO). Przechowujemy Twoją wiadomość tak długo, jak jest to potrzebne do obsługi Twojego zapytania.',
        ],
    ];

    private const TEXT = [
        'en' => [
            'heading' => 'Contact form',
            'paragraph' => 'When you send us a message through the contact form on this website, we receive the details you enter (such as your name, email address and message) so we can answer you. The form is processed by FormHaven, run by :entity in :country, which acts as our processor under a data processing agreement. FormHaven stores the messages on servers of :provider in :place and sends them to us by email through :mailer, under the EU-US Data Privacy Framework and the European Commission\'s Standard Contractual Clauses. We process these details to answer your enquiry and, where it concerns a possible order, to take steps before entering into a contract (Article 6(1)(b) GDPR); otherwise on the basis of our legitimate interest in answering messages (Article 6(1)(f) GDPR). We keep your message for as long as we need it to handle your enquiry.',
            'kept' => 'FormHaven deletes its copy after :days days.',
            'kept_one' => 'FormHaven deletes its copy after 1 day.',
            'none' => 'FormHaven deletes your answers as soon as the email to us has been sent. If that email cannot be delivered, it keeps them for at most :days days, so they are not lost.',
            'none_one' => 'FormHaven deletes your answers as soon as the email to us has been sent. If that email cannot be delivered, it keeps them for at most 1 day, so they are not lost.',
            'backup' => 'FormHaven\'s nightly backups on the same servers hold a copy for up to :backup days longer.',
            'subprocessors' => 'FormHaven lists the companies it uses at :url.',
            'notice' => 'We use your details only to answer your message. <a href="/privacy">How we handle your data</a>.',
            'note' => 'Not legal advice: check it against the site\'s own privacy policy.',
        ],
        'nl' => [
            'heading' => 'Contactformulier',
            'paragraph' => 'Als je ons een bericht stuurt via het contactformulier op deze website, ontvangen we de gegevens die je invult (zoals je naam, e-mailadres en bericht) zodat we je kunnen antwoorden. Het formulier wordt verwerkt door FormHaven, van :entity in :country, dat als onze verwerker optreedt op basis van een verwerkersovereenkomst. FormHaven bewaart de berichten op servers van :provider in :place en stuurt ze ons per e-mail via :mailer, op basis van het EU-VS Data Privacy Framework en de standaardcontractbepalingen van de Europese Commissie. We verwerken deze gegevens om je vraag te beantwoorden en, als het om een mogelijke opdracht gaat, om een overeenkomst voor te bereiden (artikel 6 lid 1 sub b AVG); in andere gevallen op basis van ons gerechtvaardigd belang om berichten te beantwoorden (artikel 6 lid 1 sub f AVG). We bewaren je bericht zolang we het nodig hebben om je vraag af te handelen.',
            'kept' => 'FormHaven verwijdert zijn kopie na :days dagen.',
            'kept_one' => 'FormHaven verwijdert zijn kopie na 1 dag.',
            'none' => 'FormHaven verwijdert je antwoorden zodra de e-mail aan ons is verstuurd. Komt die e-mail niet aan, dan bewaart FormHaven ze hooguit :days dagen, zodat ze niet verloren gaan.',
            'none_one' => 'FormHaven verwijdert je antwoorden zodra de e-mail aan ons is verstuurd. Komt die e-mail niet aan, dan bewaart FormHaven ze hooguit 1 dag, zodat ze niet verloren gaan.',
            'backup' => 'De nachtelijke back-ups van FormHaven op dezelfde servers bewaren een kopie hooguit :backup dagen langer.',
            'subprocessors' => 'De bedrijven die FormHaven inschakelt staan op :url.',
            'notice' => 'We gebruiken je gegevens alleen om je bericht te beantwoorden. <a href="/privacy">Hoe we met je gegevens omgaan</a>.',
            'note' => 'Geen juridisch advies: leg het naast de eigen privacyverklaring van de site.',
        ],
        'de' => [
            'heading' => 'Kontaktformular',
            'paragraph' => 'Wenn Sie uns über das Kontaktformular auf dieser Website eine Nachricht senden, erhalten wir die von Ihnen eingegebenen Angaben (z. B. Name, E-Mail-Adresse und Nachricht), um Ihre Anfrage zu beantworten. Das Formular wird von FormHaven verarbeitet, betrieben von :entity in :country, als unser Auftragsverarbeiter auf Grundlage eines Vertrags zur Auftragsverarbeitung (Art. 28 DSGVO). FormHaven speichert die Nachrichten auf Servern der :provider in :place und sendet sie uns per E-Mail über :mailer, abgesichert durch das EU-US Data Privacy Framework und die Standardvertragsklauseln der EU-Kommission. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO, soweit Ihre Anfrage auf einen Vertrag abzielt, sonst unser berechtigtes Interesse an der Beantwortung von Anfragen (Art. 6 Abs. 1 lit. f DSGVO). Wir speichern Ihre Nachricht, solange sie für die Bearbeitung nötig ist.',
            'kept' => 'FormHaven löscht seine Kopie nach :days Tagen.',
            'kept_one' => 'FormHaven löscht seine Kopie nach 1 Tag.',
            'none' => 'FormHaven löscht Ihre Angaben, sobald die E-Mail an uns versendet ist. Kann sie nicht zugestellt werden, bewahrt FormHaven sie höchstens :days Tage auf, damit sie nicht verloren gehen.',
            'none_one' => 'FormHaven löscht Ihre Angaben, sobald die E-Mail an uns versendet ist. Kann sie nicht zugestellt werden, bewahrt FormHaven sie höchstens 1 Tag auf, damit sie nicht verloren gehen.',
            'backup' => 'In den nächtlichen Sicherungen von FormHaven auf denselben Servern bleibt eine Kopie höchstens :backup Tage länger erhalten.',
            'subprocessors' => 'Die von FormHaven eingesetzten Unternehmen sind unter :url aufgeführt.',
            'notice' => 'Wir verwenden Ihre Angaben nur, um Ihre Nachricht zu beantworten. <a href="/datenschutz">Wie wir mit Ihren Daten umgehen</a>.',
            'note' => 'Keine Rechtsberatung: bitte mit der Datenschutzerklärung der Website abgleichen.',
        ],
        'fr' => [
            'heading' => 'Formulaire de contact',
            'paragraph' => 'Lorsque vous nous envoyez un message via le formulaire de contact de ce site web, nous recevons les informations que vous saisissez (telles que votre nom, votre adresse e-mail et votre message) afin de pouvoir vous répondre. Le formulaire est traité par FormHaven, exploité par :entity (:country), qui agit en qualité de sous-traitant en vertu d\'un accord de traitement des données. FormHaven stocke les messages sur des serveurs de :provider à :place et nous les envoie par e-mail via :mailer, dans le cadre du EU-US Data Privacy Framework et des clauses contractuelles types de la Commission européenne. Nous traitons ces données pour répondre à votre demande et, lorsqu\'il s\'agit d\'une éventuelle commande, pour exécuter des mesures précontractuelles (article 6, paragraphe 1, point b), du RGPD) ; dans les autres cas, sur la base de notre intérêt légitime à répondre aux messages (article 6, paragraphe 1, point f), du RGPD). Nous conservons votre message aussi longtemps que nécessaire pour traiter votre demande.',
            'kept' => 'FormHaven supprime sa copie après :days jours.',
            'kept_one' => 'FormHaven supprime sa copie après 1 jour.',
            'none' => 'FormHaven supprime vos réponses dès que l\'e-mail qui nous est destiné a été envoyé. Si cet e-mail ne peut pas être remis, il les conserve pendant :days jours au maximum afin qu\'elles ne soient pas perdues.',
            'none_one' => 'FormHaven supprime vos réponses dès que l\'e-mail qui nous est destiné a été envoyé. Si cet e-mail ne peut pas être remis, il les conserve pendant 1 jour au maximum afin qu\'elles ne soient pas perdues.',
            'backup' => 'Les sauvegardes nocturnes de FormHaven sur les mêmes serveurs conservent une copie jusqu\'à :backup jours supplémentaires.',
            'subprocessors' => 'FormHaven publie la liste des entreprises auxquelles il fait appel sur :url.',
            'notice' => 'Nous utilisons vos données uniquement pour répondre à votre message. <a href="/privacy">Comment nous traitons vos données</a>.',
            'note' => 'Ceci ne constitue pas un conseil juridique : vérifiez ce texte au regard de la politique de confidentialité de votre site.',
        ],
        'es' => [
            'heading' => 'Formulario de contacto',
            'paragraph' => 'Cuando nos envía un mensaje a través del formulario de contacto de este sitio web, recibimos los datos que introduce (como su nombre, dirección de correo electrónico y mensaje) para poder responderle. El formulario es procesado por FormHaven, operado por :entity (:country), que actúa como nuestro encargado del tratamiento en virtud de un contrato de encargo del tratamiento. FormHaven almacena los mensajes en servidores de :provider en :place y nos los envía por correo electrónico a través de :mailer, al amparo del EU-US Data Privacy Framework y de las cláusulas contractuales tipo de la Comisión Europea. Tratamos estos datos para responder a su consulta y, cuando se trate de un posible pedido, para aplicar medidas precontractuales (artículo 6, apartado 1, letra b), del RGPD); en los demás casos, sobre la base de nuestro interés legítimo en responder a los mensajes (artículo 6, apartado 1, letra f), del RGPD). Conservamos su mensaje durante el tiempo necesario para atender su consulta.',
            'kept' => 'FormHaven elimina su copia después de :days días.',
            'kept_one' => 'FormHaven elimina su copia después de 1 día.',
            'none' => 'FormHaven elimina sus respuestas tan pronto como se nos ha enviado el correo electrónico. Si ese correo no puede entregarse, las conserva durante un máximo de :days días para que no se pierdan.',
            'none_one' => 'FormHaven elimina sus respuestas tan pronto como se nos ha enviado el correo electrónico. Si ese correo no puede entregarse, las conserva durante un máximo de 1 día para que no se pierdan.',
            'backup' => 'Las copias de seguridad nocturnas de FormHaven en los mismos servidores conservan una copia hasta :backup días más.',
            'subprocessors' => 'FormHaven publica la lista de las empresas que utiliza en :url.',
            'notice' => 'Usamos sus datos únicamente para responder a su mensaje. <a href="/privacy">Cómo tratamos sus datos</a>.',
            'note' => 'No constituye asesoramiento jurídico: compruébelo con la política de privacidad del propio sitio.',
        ],
        'it' => [
            'heading' => 'Modulo di contatto',
            'paragraph' => 'Quando ci invii un messaggio tramite il modulo di contatto su questo sito web, riceviamo i dati che inserisci (come nome, indirizzo email e messaggio) per poterti rispondere. Il modulo è gestito da FormHaven, operato da :entity (:country), che agisce in qualità di nostro responsabile del trattamento in base a un accordo sul trattamento dei dati. FormHaven conserva i messaggi su server di :provider a :place e ce li invia via email tramite :mailer, nell\'ambito dell\'EU-US Data Privacy Framework e delle clausole contrattuali tipo della Commissione europea. Trattiamo questi dati per rispondere alla tua richiesta e, qualora riguardi un possibile ordine, per adottare misure precontrattuali (articolo 6, paragrafo 1, lettera b), del GDPR); negli altri casi sulla base del nostro legittimo interesse a rispondere ai messaggi (articolo 6, paragrafo 1, lettera f), del GDPR). Conserviamo il tuo messaggio per il tempo necessario a gestire la tua richiesta.',
            'kept' => 'FormHaven elimina la propria copia dopo :days giorni.',
            'kept_one' => 'FormHaven elimina la propria copia dopo 1 giorno.',
            'none' => 'FormHaven elimina le tue risposte non appena l\'email a noi indirizzata è stata inviata. Se tale email non può essere recapitata, le conserva per al massimo :days giorni, affinché non vadano perse.',
            'none_one' => 'FormHaven elimina le tue risposte non appena l\'email a noi indirizzata è stata inviata. Se tale email non può essere recapitata, le conserva per al massimo 1 giorno, affinché non vadano perse.',
            'backup' => 'I backup notturni di FormHaven sugli stessi server conservano una copia fino a :backup giorni in più.',
            'subprocessors' => 'FormHaven elenca le aziende di cui si avvale su :url.',
            'notice' => 'Utilizziamo i tuoi dati solo per rispondere al tuo messaggio. <a href="/privacy">Come trattiamo i tuoi dati</a>.',
            'note' => 'Non costituisce consulenza legale: verificalo rispetto all\'informativa sulla privacy del sito.',
        ],
        'pt' => [
            'heading' => 'Formulário de contacto',
            'paragraph' => 'Quando nos envia uma mensagem através do formulário de contacto neste website, recebemos os dados que introduz (como o seu nome, endereço de e-mail e mensagem) para lhe podermos responder. O formulário é processado pelo FormHaven, operado por :entity (:country), que atua como nosso subcontratante ao abrigo de um acordo de tratamento de dados. O FormHaven armazena as mensagens em servidores da :provider em :place e envia-nos as mesmas por e-mail através da :mailer, ao abrigo do EU-US Data Privacy Framework e das cláusulas contratuais-tipo da Comissão Europeia. Tratamos estes dados para responder ao seu pedido e, quando diga respeito a uma eventual encomenda, para diligências pré-contratuais (artigo 6.º, n.º 1, alínea b), do RGPD); nos restantes casos, com base no nosso interesse legítimo em responder a mensagens (artigo 6.º, n.º 1, alínea f), do RGPD). Conservamos a sua mensagem durante o tempo necessário para tratar o seu pedido.',
            'kept' => 'O FormHaven elimina a sua cópia após :days dias.',
            'kept_one' => 'O FormHaven elimina a sua cópia após 1 dia.',
            'none' => 'O FormHaven elimina as suas respostas assim que o e-mail para nós é enviado. Se esse e-mail não puder ser entregue, conserva-as durante, no máximo, :days dias, para que não se percam.',
            'none_one' => 'O FormHaven elimina as suas respostas assim que o e-mail para nós é enviado. Se esse e-mail não puder ser entregue, conserva-as durante, no máximo, 1 dia, para que não se percam.',
            'backup' => 'As cópias de segurança noturnas do FormHaven nos mesmos servidores mantêm uma cópia por até mais :backup dias.',
            'subprocessors' => 'O FormHaven lista as empresas que utiliza em :url.',
            'notice' => 'Utilizamos os seus dados apenas para responder à sua mensagem. <a href="/privacy">Como tratamos os seus dados</a>.',
            'note' => 'Não constitui aconselhamento jurídico: verifique este texto face à política de privacidade do próprio site.',
        ],
        'pl' => [
            'heading' => 'Formularz kontaktowy',
            'paragraph' => 'Gdy wysyłasz do nas wiadomość za pośrednictwem formularza kontaktowego na tej stronie internetowej, otrzymujemy podane przez Ciebie dane (takie jak imię i nazwisko, adres e-mail oraz treść wiadomości), aby móc Ci odpowiedzieć. Formularz jest obsługiwany przez usługę FormHaven, prowadzoną przez :entity (:country), która działa jako nasz podmiot przetwarzający na podstawie umowy powierzenia przetwarzania danych. FormHaven przechowuje wiadomości na serwerach :provider w :place i wysyła je do nas pocztą elektroniczną za pośrednictwem :mailer, na podstawie programu EU-US Data Privacy Framework oraz standardowych klauzul umownych Komisji Europejskiej. Przetwarzamy te dane, aby odpowiedzieć na Twoje zapytanie, a w przypadku ewentualnego zamówienia w celu podjęcia działań przed zawarciem umowy (art. 6 ust. 1 lit. b RODO); w pozostałych przypadkach na podstawie naszego prawnie uzasadnionego interesu polegającego na udzielaniu odpowiedzi na wiadomości (art. 6 ust. 1 lit. f RODO). Przechowujemy Twoją wiadomość tak długo, jak jest to potrzebne do obsługi Twojego zapytania.',
            'kept' => 'FormHaven usuwa swoją kopię po :days dniach.',
            'kept_one' => 'FormHaven usuwa swoją kopię po 1 dniu.',
            'none' => 'FormHaven usuwa Twoje odpowiedzi natychmiast po wysłaniu do nas wiadomości e-mail. Jeśli ta wiadomość nie może zostać dostarczona, przechowuje je przez maksymalnie :days dni, aby nie zostały utracone.',
            'none_one' => 'FormHaven usuwa Twoje odpowiedzi natychmiast po wysłaniu do nas wiadomości e-mail. Jeśli ta wiadomość nie może zostać dostarczona, przechowuje je przez maksymalnie 1 dzień, aby nie zostały utracone.',
            'backup' => 'Nocne kopie zapasowe FormHaven na tych samych serwerach przechowują kopię do :backup dni dłużej.',
            'subprocessors' => 'FormHaven wymienia firmy, z których korzysta, pod adresem :url.',
            'notice' => 'Wykorzystujemy Twoje dane wyłącznie w celu odpowiedzi na Twoją wiadomość. <a href="/privacy">Jak przetwarzamy Twoje dane</a>.',
            'note' => 'To nie jest porada prawna: sprawdź ten tekst pod kątem polityki prywatności danej strony.',
        ],
    ];
}
