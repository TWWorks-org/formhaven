<?php

use App\Actions\ReceiveSubmission;
use App\Models\Form;
use App\Models\FormRecipient;
use App\Support\Bill;

// Form templates, one page each at /templates/{slug}, rendered by
// resources/views/content/template.blade.php. Every page must carry its own
// fields, intro, variations and questions: a shared layout is fine, copied
// content is not.
return [

    'withdrawal-form' => [
        'name' => 'EU withdrawal form',
        'title' => 'EU withdrawal form template in HTML',
        'description' => 'The model withdrawal form from Annex I(B) of Directive 2011/83/EU as a ready-to-paste HTML form. Requests are stored in the EU and emailed to you.',
        'h1' => 'EU withdrawal form for your web shop, in HTML',
        'intro' => 'The model form from Annex I(B) of the Consumer Rights Directive (2011/83/EU), ready to paste. Customers fill it in on your site, and each request is stored in the EU and emailed to you with the date it arrived.',
        'card' => 'The model form from the Consumer Rights Directive',
        'notice' => 'To [YOUR SHOP NAME, ADDRESS AND EMAIL]: I hereby give notice that I withdraw from my contract for the following goods or service.',
        'submit' => 'Send withdrawal',
        'fields' => [
            ['goods_or_service', 'Goods or service', 'text', true],
            ['ordered_on', 'Ordered on', 'date', false],
            ['received_on', 'Received on', 'date', false],
            ['name', 'Your name', 'text', true],
            ['address', 'Your address', 'textarea', true],
            ['email', 'Your email', 'email', true],
        ],
        'variations' => [
            ['Model form only', 'The fields the directive names, nothing more. Best for a small shop with one kind of product.'],
            ['With an order number', 'Add an input named order_number so you find the order in your shop system in one search.'],
            ['With a reason field', 'An optional textarea named reason. Keep it optional: a customer never has to give a reason to withdraw.'],
        ],
        'faq' => [
            ['Do I have to offer this form?', 'You must give consumers the model withdrawal form with your pre-contract information (Article 6(1)(h) of the directive). Offering it on your website is optional (Article 11(3)). If you do, you must confirm receipt on a durable medium, such as an email, without delay.'],
            ['Does FormHaven send that confirmation to the customer?', 'Not yet. You get each request by email with the date it arrived, and you press Reply to confirm it to the customer.'],
            ['Can a customer withdraw without this form?', 'Yes. The directive also accepts any other clear statement, such as a plain email. The form makes the request easy to give and easy for you to find.'],
            ['Is this legal advice?', 'No. It is the model text from the directive as an HTML form. Check your national rules with your own adviser.'],
        ],
    ],

    'contact-form' => [
        'name' => 'Contact form',
        'title' => 'HTML contact form template that works without a server',
        'description' => 'A copy-paste HTML contact form that sends every message to your inbox. Stored in the EU, spam filtered, no server or plugin needed.',
        'h1' => 'HTML contact form that works without a server',
        'intro' => 'Name, email and message: the form most client sites need. Paste it in, put your FormHaven address in the action, and every message lands in your inbox with Reply going straight to the visitor.',
        'card' => 'Name, email and message',
        'notice' => null,
        'submit' => 'Send message',
        'fields' => [
            ['name', 'Your name', 'text', true],
            ['email', 'Your email', 'email', true],
            ['message', 'Message', 'textarea', true],
        ],
        'variations' => [
            ['Minimal', 'Only email and message. The fewer fields, the more people finish the form.'],
            ['With a phone number', 'Add an input named phone with type tel for clients who would rather be called back.'],
            ['With a subject choice', 'A select named subject (quote, support, other) so you can sort messages in your inbox by it.'],
        ],
        'faq' => [
            ['Where does a message go after the visitor presses Send?', 'It is stored on our EU servers and emailed to you. The visitor sees our thank-you page, with a button back to your site once you save its address, or your own page if you set one.'],
            ['How do I answer the visitor?', 'Press Reply in your email. The visitor\'s address from the email field is set as the reply address.'],
            ['What stops spam?', 'The hidden _gotcha field and a rate limit. Bots that fill in the hidden field go to a separate spam list and are never emailed or counted against your limit. You can also list your sites in the form\'s settings, so a copy of the form on any other site goes to spam too. Messages stuffed with links go to spam on their own, and a form that still gets spam can turn on the invisible bot check or add its own spam words.'],
        ],
    ],

    'quote-request-form' => (function () {
        $p = config('billing.per_form');
        $recipients = FormRecipient::MAX_PER_FORM;

        return [
            'name' => 'Quote request form',
            'title' => 'Quote request form template in HTML for client sites',
            'description' => 'A copy-paste HTML quote request form with service, budget and timeline. Every request is stored in the EU and emailed to you, your client or both.',
            'h1' => 'Quote request form that emails you and your client',
            'intro' => 'It asks who the customer is, what they need, a rough budget and a start date, so the business can price the job before it calls back. Paste it into the client\'s site and each request lands in their inbox, yours, or both, with Reply going to the customer.',
            'card' => 'Service, budget, timeline and the job',
            'notice' => null,
            'submit' => 'Request a quote',
            'hidden' => [
                ['_subject', 'New quote request'],
                ['_next', '/thanks'],
            ],
            'fields' => [
                ['name', 'Your name', 'text', true],
                ['email', 'Your email', 'email', true],
                ['phone', 'Phone (optional)', 'tel', false],
                ['company', 'Company (optional)', 'text', false],
                ['service', 'What do you need?', 'select', true, ['New project', 'Repair or maintenance', 'Advice or a site visit', 'Something else']],
                ['budget', 'Budget in euros (optional)', 'select', false, ['Under 1,000', '1,000 to 5,000', '5,000 to 15,000', 'Over 15,000', 'Not sure yet']],
                ['timeline', 'Start date (optional)', 'select', false, ['As soon as possible', 'Within a month', 'In 1 to 3 months', 'No fixed date']],
                ['details', 'Describe the job', 'textarea', true],
            ],
            'footnote' => ['We use these details only to answer your request.', 'How we handle your data'],
            'field_notes' => [
                ['Name and email', 'Required. The field is named email, so pressing Reply on the request answers the customer. If the site already uses that name for something else, call it _replyto instead.'],
                ['Phone and company', 'Optional. Keep phone for a business that calls back rather than emails. Make company required only if the client quotes businesses alone. Each extra required field is one more reason to give up.'],
                ['What do you need?', 'Required. Rewrite this list for each client with their own four or five services, and whoever reads the request knows who should answer before opening it.'],
                ['Budget and start date', 'Ranges, so the customer answers in one click and the business can tell a small job from a big one. Cut the budget for work that is only priced after a visit.'],
                ['Describe the job', 'Required. This is where sizes, the address of the job and a link to photos go. Up to '.number_format(ReceiveSubmission::MAX_VALUE_LENGTH).' characters are kept, and a request with more than '.ReceiveSubmission::MAX_LINKS.' links goes to spam.'],
                ['The hidden fields', '_subject puts New quote request in the email subject, so requests stand out from other mail. _next sends the customer to the /thanks page on the client\'s site; leave it out and they see our thank-you page, with a link back.'],
            ],
            'variations' => [
                ['For trades that visit first', 'Drop budget and start date, and add an input named postcode. The business sees at once whether the job is in its area.'],
                ['For studios and agencies', 'Make company required and add an input named website with type url for the customer\'s current site. Set the budget ranges to what the studio really charges.'],
                ['One form for every service page', 'Put the same form on each service page and mark that page\'s service as selected in the list. Every request arrives on one form, which is one form on your bill.'],
            ],
            'setup' => [
                'heading' => 'Put it live on a client site',
                'items' => [
                    ['Send the requests to your client', 'Add up to '.$recipients.' addresses besides yours, such as your client\'s. Each one confirms by a link we email them. Their copies show your sender name and no FormHaven branding, and you can stop your own copy once they have confirmed.', ['Send to several addresses', 'guides.show', 'send-form-submissions-to-multiple-emails']],
                    ['Add the privacy paragraph', 'A quote form collects names, email addresses and phone numbers, so the client\'s privacy policy needs a paragraph about it. Each form in your dashboard gives you one, in eight languages (English, Dutch, German, French, Spanish, Italian, Portuguese or Polish), filled in from that form\'s own settings. Point the link above the button at that page.', ['The privacy paragraph', 'guides.show', 'contact-form-privacy-policy']],
                    ['One form per client site', 'You pay '.Bill::format($p['monthly_eur']).' per form a month for the first '.$p['full_price_forms'].' forms and '.Bill::format($p['lower_monthly_eur']).' from the '.Bill::firstLowerForm().', with '.$p['min_forms'].' forms as the smallest bill. Extra recipients come with every form at no extra cost.', ['See pricing', 'pricing', null]],
                ],
            ],
            'faq' => [
                ['How do customers send photos of the job?', 'By email, once the business replies. FormHaven takes text fields only, so this form asks for a description, and the reply asks for photos. A link to a shared album in the description works too.'],
                ['Who gets each request?', 'You, until your client presses the link in their confirmation email. From then on they get every request too, and you choose whether you keep your own copy. In every copy, Reply goes to the customer.'],
                ['Can the thank-you page be on the client\'s site?', 'Yes. The hidden _next field sends the customer to /thanks on the site the form was sent from. Only pages on that site, or on the site saved in the form\'s settings, are accepted. A thank-you page saved in the settings wins over _next.'],
                ['How long are requests kept?', Form::DEFAULT_RETENTION_DAYS.' days unless you change it. Set any number from 1 to 365 days per form, or keep nothing, so each request is deleted as soon as its emails are sent.'],
                ['What stops spam on a quote form?', 'The hidden _gotcha field catches the bots that fill in every input. Requests with more than '.ReceiveSubmission::MAX_LINKS.' links go to spam too. If spam still gets through, add your own spam words, list the client\'s site so copies of the form elsewhere go to spam, or turn on the invisible bot check. Spam is never emailed to you or your client.'],
            ],
        ];
    })(),

    'feedback-form' => (function () {
        $p = config('billing.per_form');
        $recipients = FormRecipient::MAX_PER_FORM;

        return [
            'name' => 'Feedback form',
            'title' => 'HTML feedback form template that emails and stores replies',
            'description' => 'A copy-paste HTML feedback form template with rating, topic, message and optional email. Responses are stored in the EU, spam filtered and emailed to you.',
            'h1' => 'HTML feedback form that works without a server',
            'intro' => 'Ask visitors how a page or job went without adding a survey widget. Paste the HTML into your site, point the action at your FormHaven address, and each response lands in your inbox and stays searchable in your dashboard, stored in the EU.',
            'card' => 'Rating, topic, message and an optional reply address',
            'notice' => null,
            'submit' => 'Send feedback',
            'hidden' => [
                ['_subject', 'New website feedback'],
                ['_next', '/thanks'],
            ],
            'fields' => [
                ['rating', 'How was your experience?', 'select', true, ['5 (Worked well)', '4 (Good, small rough edges)', '3 (Okay)', '2 (Hard to use)', '1 (Did not work)']],
                ['topic', 'What is this about?', 'select', true, ['Website or page', 'Product or service', 'Support', 'Pricing', 'Something else']],
                ['message', 'What worked or got in your way?', 'textarea', true],
                ['page_or_order', 'Page or order number (optional)', 'text', false],
                ['email', 'Your email, if you want a reply (optional)', 'email', false],
            ],
            'footnote' => ['We read every note to improve our service.', 'How we handle your data'],
            'field_notes' => [
                ['How was your experience?', 'Required. A five-point select works in plain HTML with no script, exports cleanly to CSV and lets you spot low scores in your inbox at a glance.'],
                ['What is this about?', 'Required. Swap the five options for the parts of your client\'s business so bug reports and billing questions sort themselves.'],
                ['What worked or got in your way?', 'Required. Asking a concrete question gets specifics instead of one-word answers. Up to '.number_format(ReceiveSubmission::MAX_VALUE_LENGTH).' characters are stored per field, and messages with more than '.ReceiveSubmission::MAX_LINKS.' links go straight to spam.'],
                ['Page or order number', 'Optional. Gives you context when someone reports a broken page or a late delivery. On a static site you can also pre-fill it from the page URL in a hidden input.'],
                ['Your email, if you want a reply', 'Optional on purpose. Visitors report problems more candidly when they do not have to hand over an email address. When someone does fill it in, pressing Reply in your inbox answers them directly.'],
                ['The hidden fields', '_subject tags every notification email as New website feedback, and _next sends the visitor to /thanks on the site after they submit. Leave _next out to use our default thank-you page with a link back.'],
            ],
            'variations' => [
                ['One-question pulse at the bottom of docs', 'Keep only the rating select and the message textarea, and add a hidden input named page_url with the current path. Readers answer in ten seconds without leaving the docs layout.'],
                ['Post-project check-in for agencies', 'Link clients to a dedicated /feedback page after launch, swap topic for project phase, and make email required if you track responses by client.'],
                ['Keep feedback on the page with fetch', 'Post the form with fetch and an Accept: application/json header so the thank-you message replaces the form inline without a page reload.'],
            ],
            'setup' => [
                'heading' => 'Put it live on a client site',
                'items' => [
                    ['Route copies to the right team', 'Add up to '.$recipients.' confirmed recipient addresses per form, with no FormHaven branding on their emails, or export every stored response as CSV from the dashboard.', ['Send to several addresses', 'guides.show', 'send-form-submissions-to-multiple-emails']],
                    ['Add the privacy paragraph', 'Even an optional email field collects personal data when filled in. Each form generates a ready-to-check privacy paragraph in eight languages from its live retention and storage settings.', ['The privacy paragraph', 'guides.show', 'contact-form-privacy-policy']],
                    ['Counted like any other form', 'Forms cost '.Bill::format($p['monthly_eur']).' per form a month for the first '.$p['full_price_forms'].' forms and '.Bill::format($p['lower_monthly_eur']).' from the '.Bill::firstLowerForm().', starting at '.$p['min_forms'].' forms, with '.number_format($p['submissions']).' monthly submissions added to your pool per form.', ['See pricing', 'pricing', null]],
                ],
            ],
            'faq' => [
                ['Why use an HTML feedback form template instead of a survey widget?', 'A plain HTML form takes your site\'s own CSS and keeps every response in the EU under your retention setting, with no third-party script or cookies on the page.'],
                ['What happens when a visitor leaves the email field blank?', 'The feedback is stored and emailed to you as normal, without a Reply-To header. If a visitor types an invalid email address such as a@b, the form asks them to fix it or clear the field.'],
                ['Can I export responses to a spreadsheet?', 'Yes. Every stored response can be searched in the dashboard and downloaded as a CSV file with one column per field, or forwarded to your own endpoint via signed webhook.'],
                ['How long are feedback submissions kept?', Form::DEFAULT_RETENTION_DAYS.' days by default. You can set any retention period from 1 to 365 days on the form, or keep nothing so each note is emailed and then deleted.'],
            ],
        ];
    })(),

];
