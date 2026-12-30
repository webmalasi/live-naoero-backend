<?php

namespace App\Services\Email;

/**
 * Every email the system sends, with its starting wording. Admin > Email
 * keeps an editable copy of each (email_templates); a new entry here shows
 * up there by itself. Staff alerts go to their own To/CC/BCC, or the default
 * alert recipients; customer emails go to the person concerned, plus any
 * extra To/CC/BCC.
 *
 * Placeholders are written {{name}}. {{details}} on a line of its own
 * becomes a table of everything the person filled in.
 */
final class EmailCatalog
{
    public const STAFF = 'staff';

    public const CUSTOMER = 'customer';

    /** Placeholders every email has. */
    public const COMMON = [
        'site_name' => 'Naoero Airlines',
        'website_url' => 'https://napacificbridge.info',
        'date' => '30 Dec 2026, 10:45',
    ];

    /** Website enquiry forms: type => [page, label, staff alert subject, thanks line]. */
    private const INQUIRIES = [
        'contact' => ['Contact Us', 'contact message', 'New contact message: {{subject}}', 'Thank you for contacting Naoero Airlines. We have received your message and our team will reply as soon as possible, usually within two business days.'],
        'feedback' => ['Feedback', 'passenger feedback', 'New passenger feedback: {{subject}}', 'Thank you for taking the time to share your feedback with Naoero Airlines. Every comment is read by our customer care team.'],
        'group_booking' => ['Group Bookings', 'group booking request', 'New group booking request: {{subject}}', 'Thank you for your group booking request. Our groups team will prepare a quote and contact you shortly.'],
        'charter' => ['Charter', 'charter enquiry', 'New charter enquiry: {{subject}}', 'Thank you for your charter enquiry. Our flight operations team will review your request and respond promptly.'],
        'acmi' => ['ACMI Lease', 'ACMI lease enquiry', 'New ACMI lease enquiry: {{subject}}', 'Thank you for your ACMI lease enquiry. Our commercial team will be in touch with you soon.'],
        'freight' => ['Freight & Cargo', 'freight quote request', 'New freight quote request: {{subject}}', 'Thank you for your freight quote request. Our cargo team will get back to you with rates shortly.'],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $all = null;

    /**
     * @return array<string, array{category: string, group: string, name: string, audience: string, description: string,
     *     trigger: string, active: bool, subject: string, heading: ?string, body: string, button_label: ?string,
     *     button_url: ?string, reply_to: ?string, placeholders: array<string, string|array<string, string>>, panel: ?string}>
     */
    public static function all(): array
    {
        return self::$all ??= array_map(fn (array $e) => $e + [
            'heading' => null, 'button_label' => null, 'button_url' => null, 'reply_to' => null, 'panel' => null, 'active' => true,
        ], [...self::inquiries(), ...self::others()]);
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** Sample values for the preview and test emails. */
    public static function samples(string $key): array
    {
        return [...self::COMMON, ...(self::find($key)['placeholders'] ?? [])];
    }

    /** @return array<string, array<string, mixed>> */
    private static function inquiries(): array
    {
        $out = [];
        foreach (self::INQUIRIES as $type => [$page, $label, $subject, $thanks]) {
            $samples = [
                'form_name' => $page,
                'reference' => 'INQ-1042',
                'name' => 'Jane Citizen',
                'email' => 'jane@example.com',
                'phone' => '+674 557 1234',
                'subject' => match ($type) {
                    'contact' => 'Baggage question',
                    'feedback' => 'Passenger Feedback: Cabin crew',
                    'charter' => 'Charter Inquiry: Passenger charter',
                    'acmi' => 'ACMI Lease Inquiry: Pacific Air Partners',
                    default => 'Nauru to Brisbane',
                },
                'message' => 'Hello, I would like some more information please.',
                'details' => ['First name' => 'Jane', 'Last name' => 'Citizen', 'Email' => 'jane@example.com', 'Phone' => '+674 557 1234', 'Subject' => 'Baggage question', 'Message' => 'Hello, I would like some more information please.'],
                'admin_link' => 'https://api.napacificbridge.info/admin/inquiries/1042',
            ];
            $out["inquiry.{$type}.staff"] = [
                'category' => 'Website forms',
                'group' => $page,
                'name' => 'New '.$label.' (staff alert)',
                'audience' => self::STAFF,
                'description' => "Tells staff that someone has sent the {$page} form on the website. Reply goes straight to the person.",
                'trigger' => "{$page} form on the website",
                'subject' => $subject,
                'heading' => 'New '.$label,
                'body' => "**{{name}}** sent the {$page} form on the website.\n\n**Reference:** {{reference}}\n**Email:** {{email}}\n**Phone:** {{phone}}\n\n{{details}}\n\nReply to this email to answer {{name}} directly.",
                'button_label' => 'Open in admin',
                'button_url' => '{{admin_link}}',
                'reply_to' => '{{email}}',
                'placeholders' => $samples,
            ];
            $out["inquiry.{$type}.customer"] = [
                'category' => 'Website forms',
                'group' => $page,
                'name' => 'We received your '.$label.' (to the customer)',
                'audience' => self::CUSTOMER,
                'description' => "Confirms to the person who sent the {$page} form that it arrived.",
                'trigger' => "{$page} form on the website",
                'active' => false,
                'subject' => 'We received your '.$label.' ({{reference}})',
                'heading' => 'Thank you, {{name}}',
                'body' => "{$thanks}\n\n**Your reference:** {{reference}}\n\nHere is a copy of what you sent us:\n\n{{details}}\n\nKind regards,\nThe Naoero Airlines team",
                'button_label' => 'Visit our website',
                'button_url' => '{{website_url}}',
                'placeholders' => $samples,
            ];
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    private static function others(): array
    {
        $application = [
            'job_title' => 'Cabin Crew',
            'name' => 'Jane Citizen',
            'first_name' => 'Jane',
            'email' => 'jane@example.com',
            'phone' => '+674 557 1234',
            'cover_letter' => 'I would love to join the Naoero Airlines team.',
            'cv' => 'Attached in the admin panel',
            'reference' => 'APP-218',
            'details' => ['Position' => 'Cabin Crew', 'Name' => 'Jane Citizen', 'Email' => 'jane@example.com', 'Phone' => '+674 557 1234', 'CV' => 'Uploaded (open it in the admin panel)', 'Cover letter' => 'I would love to join the Naoero Airlines team.'],
            'admin_link' => 'https://api.napacificbridge.info/admin/job-applications',
        ];
        $giftOrder = [
            'order_number' => 'GC-20261230-0007',
            'amount' => 'AUD 150.00',
            'buyer_name' => 'Jane Citizen',
            'buyer_email' => 'jane@example.com',
            'recipient_name' => 'Sam Citizen',
            'recipient_email' => 'sam@example.com',
            'details' => ['Order number' => 'GC-20261230-0007', 'Amount' => 'AUD 150.00', 'Quantity' => '1', 'Buyer' => 'Jane Citizen · jane@example.com', 'Recipient' => 'Sam Citizen · sam@example.com', 'Delivery' => 'digital'],
            'admin_link' => 'https://api.napacificbridge.info/admin/shop/orders',
        ];

        return [
            'careers.application.staff' => [
                'category' => 'Careers',
                'group' => 'Job applications',
                'name' => 'New job application (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells HR that someone has applied for a job opening. The CV stays private: open it from the admin panel.',
                'trigger' => 'Apply form on a job opening (website and app)',
                'subject' => 'New application: {{job_title}} from {{name}}',
                'heading' => 'New job application',
                'body' => "**{{name}}** has applied for **{{job_title}}**.\n\n{{details}}\n\nThe CV is kept private: open it from the admin panel.",
                'button_label' => 'Review application',
                'button_url' => '{{admin_link}}',
                'reply_to' => '{{email}}',
                'placeholders' => $application,
            ],
            'careers.application.applicant' => [
                'category' => 'Careers',
                'group' => 'Job applications',
                'name' => 'Application received (to the applicant)',
                'audience' => self::CUSTOMER,
                'description' => 'Confirms to the applicant that their application arrived.',
                'trigger' => 'Apply form on a job opening (website and app)',
                'active' => false,
                'subject' => 'Your application for {{job_title}}',
                'heading' => 'Thank you for applying, {{first_name}}',
                'body' => "We have received your application for **{{job_title}}** at Naoero Airlines.\n\nOur team reviews every application carefully. If your experience matches the role, we will contact you about the next steps.\n\n**Your reference:** {{reference}}\n\nKind regards,\nNaoero Airlines Human Resources",
                'placeholders' => $application,
            ],
            'newsletter.subscribed.staff' => [
                'category' => 'Website forms',
                'group' => 'Newsletter',
                'name' => 'New newsletter subscriber (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells staff that someone has joined the newsletter list.',
                'trigger' => 'Newsletter sign-up box on the website',
                'subject' => 'New newsletter subscriber: {{email}}',
                'heading' => 'New newsletter subscriber',
                'body' => "**{{email}}** has subscribed to the Naoero Airlines newsletter.\n\nSubscribers so far: **{{total}}**",
                'button_label' => 'View subscribers',
                'button_url' => '{{admin_link}}',
                'placeholders' => ['email' => 'jane@example.com', 'name' => 'Jane Citizen', 'total' => '128', 'admin_link' => 'https://api.napacificbridge.info/admin/newsletter'],
            ],
            'newsletter.subscribed.subscriber' => [
                'category' => 'Website forms',
                'group' => 'Newsletter',
                'name' => 'Welcome to the newsletter (to the subscriber)',
                'audience' => self::CUSTOMER,
                'description' => 'Welcomes a new newsletter subscriber.',
                'trigger' => 'Newsletter sign-up box on the website',
                'active' => false,
                'subject' => 'Welcome to the Naoero Airlines newsletter',
                'heading' => 'You are on the list',
                'body' => "Thank you for subscribing to the Naoero Airlines newsletter.\n\nYou will be the first to hear about our specials, new routes and travel news.\n\nKind regards,\nThe Naoero Airlines team",
                'button_label' => 'See our specials',
                'button_url' => '{{website_url}}/specials',
                'placeholders' => ['email' => 'jane@example.com', 'name' => 'Jane Citizen', 'total' => '128'],
            ],
            'giftcard.order.staff' => [
                'category' => 'Shop & gift cards',
                'group' => 'Gift card orders',
                'name' => 'New gift card order (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells staff that someone has ordered a gift card through the website form.',
                'trigger' => 'Gift card order form on the website',
                'subject' => 'New gift card order {{order_number}} ({{amount}})',
                'heading' => 'New gift card order',
                'body' => "**{{buyer_name}}** ({{buyer_email}}) ordered a **{{amount}}** gift card.\n\n{{details}}",
                'button_label' => 'Open gift card orders',
                'button_url' => '{{admin_link}}',
                'reply_to' => '{{buyer_email}}',
                'placeholders' => $giftOrder,
            ],
            'giftcard.order.buyer' => [
                'category' => 'Shop & gift cards',
                'group' => 'Gift card orders',
                'name' => 'Gift card order received (to the buyer)',
                'audience' => self::CUSTOMER,
                'description' => 'Confirms the gift card order to the buyer.',
                'trigger' => 'Gift card order form on the website',
                'active' => false,
                'subject' => 'Your gift card order {{order_number}}',
                'heading' => 'Thank you for your order',
                'body' => "Dear {{buyer_name}},\n\nWe have received your order for a **{{amount}}** Naoero Airlines gift card.\n\n**Order number:** {{order_number}}\n\nWe will email the gift card once it has been issued.\n\nKind regards,\nThe Naoero Airlines team",
                'placeholders' => $giftOrder,
            ],
            'giftcard.issued' => [
                'category' => 'Shop & gift cards',
                'group' => 'Gift cards',
                'name' => 'Gift card (to the recipient and buyer)',
                'audience' => self::CUSTOMER,
                'description' => 'Sends the gift card with its code to the recipient, and a copy to the buyer. Also used by "Resend" in Shop Sales.',
                'trigger' => 'A gift card is paid for in the app, or resent by staff',
                'subject' => '{{intro}} a Naoero Airlines gift card ({{amount}})',
                'heading' => '{{greeting}}',
                'body' => "{{gift_message}}\n\nUse the code below when you book flights with Naoero Airlines, on our website or in the Naoero Airlines app. It is valid until **{{expires}}**.\n\nKeep this email safe: anyone with the code can use the card.",
                'button_label' => 'Book a flight',
                'button_url' => '{{website_url}}',
                'panel' => 'emails.panels.gift-card',
                'placeholders' => [
                    'intro' => 'Jane Citizen sent you',
                    'greeting' => 'Sam, Jane Citizen sent you a gift',
                    'gift_message' => '"Happy birthday! Enjoy a trip home."',
                    'buyer_name' => 'Jane Citizen',
                    'recipient_name' => 'Sam Citizen',
                    'amount' => 'AUD 150.00',
                    'code' => 'NAO-7KQ2-9XMB',
                    'expires' => '30 Dec 2029',
                ],
            ],
            'shop.order_paid.staff' => [
                'category' => 'Shop & gift cards',
                'group' => 'Shop orders',
                'name' => 'New paid shop order (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells the shop team that an order has been paid in the app, so it can be packed and sent.',
                'trigger' => 'Payment received for a shop order',
                'subject' => 'Paid shop order {{order_number}} ({{total}})',
                'heading' => 'New paid order',
                'body' => "**{{customer_name}}** ({{customer_email}}) paid **{{total}}** for order **{{order_number}}**.\n\n{{details}}",
                'button_label' => 'Open the order',
                'button_url' => '{{admin_link}}',
                'reply_to' => '{{customer_email}}',
                'placeholders' => ['order_number' => 'NS-20261230-0012', 'total' => 'AUD 89.00', 'customer_name' => 'Jane Citizen', 'customer_email' => 'jane@example.com', 'details' => ['2 × Naoero cap (Navy)' => 'AUD 50.00', '1 × Travel mug' => 'AUD 29.00', 'Delivery' => 'AUD 10.00', 'Total paid' => 'AUD 89.00'], 'admin_link' => 'https://api.napacificbridge.info/admin/sales'],
            ],
            'shop.return_requested.staff' => [
                'category' => 'Shop & gift cards',
                'group' => 'Returns & support',
                'name' => 'New return or exchange request (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells the shop team that a customer has asked to return or exchange items.',
                'trigger' => 'Return request in the app',
                'subject' => 'Return request {{return_number}} for order {{order_number}}',
                'heading' => 'New return request',
                'body' => "**{{customer_name}}** asked for a **{{type}}** on order **{{order_number}}**.\n\n**Items:** {{items}}\n**Reason:** {{reason}}\n\n{{notes}}",
                'button_label' => 'Open the request',
                'button_url' => '{{admin_link}}',
                'reply_to' => '{{customer_email}}',
                'placeholders' => ['return_number' => 'RT-1007', 'order_number' => 'NS-20261230-0012', 'type' => 'return', 'customer_name' => 'Jane Citizen', 'customer_email' => 'jane@example.com', 'items' => '1 × Naoero cap (Navy)', 'reason' => 'Wrong size', 'notes' => 'Please send a larger one.', 'admin_link' => 'https://api.napacificbridge.info/admin/sales/returns'],
            ],
            'shop.support_requested.staff' => [
                'category' => 'Shop & gift cards',
                'group' => 'Returns & support',
                'name' => 'New shop help request (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells the shop team that a customer has asked for help with an order.',
                'trigger' => 'Help request in the app',
                'subject' => 'Help request {{number}}: {{topic}}',
                'heading' => 'New help request',
                'body' => "**{{customer_name}}** asked for help: **{{topic}}**.\n\n{{message}}",
                'button_label' => 'Answer the request',
                'button_url' => '{{admin_link}}',
                'placeholders' => ['number' => 'HR-1003', 'topic' => 'Where is my order?', 'customer_name' => 'Jane Citizen', 'customer_email' => 'jane@example.com', 'message' => 'My order has not arrived yet.', 'admin_link' => 'https://api.napacificbridge.info/admin/sales/support'],
            ],
            'shop.low_stock.staff' => [
                'category' => 'Shop & gift cards',
                'group' => 'Inventory',
                'name' => 'Daily low stock list (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Every morning at 8:00, lists the shop items that are low or sold out and how many to reorder. Not sent when everything is in stock.',
                'trigger' => 'Every day at 8:00 when items are low',
                'subject' => 'Naoero Shop: {{count}} item(s) low or sold out',
                'heading' => 'Stock needing attention',
                'body' => "These shop items are low or sold out:\n\n{{details}}",
                'button_label' => 'Open inventory',
                'button_url' => '{{admin_link}}',
                'placeholders' => ['count' => '3', 'details' => ['Naoero cap (Navy) [CAP-NVY]' => '2 available (low), reorder 20', 'Travel mug [MUG-01]' => '0 available (SOLD OUT), reorder 24'], 'admin_link' => 'https://api.napacificbridge.info/admin/inventory'],
            ],
            'booking.refund_request.staff' => [
                'category' => 'Bookings & customers',
                'group' => 'Refund requests',
                'name' => 'New refund request (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells the reservations team that a customer has asked for a flight refund.',
                'trigger' => 'Refund request on the website or in the app',
                'subject' => 'Refund request {{reference}} for booking {{pnr}}',
                'heading' => 'New refund request',
                'body' => "**{{customer_name}}** asked for a refund on booking **{{pnr}}**.\n\n**Passengers:** {{passengers}}\n**Reason:** {{reason}}\n**Phone:** {{phone}}\n\n{{notes}}",
                'button_label' => 'Open the request',
                'button_url' => '{{admin_link}}',
                'reply_to' => '{{customer_email}}',
                'placeholders' => ['reference' => 'RF-4821', 'pnr' => 'ABC123', 'customer_name' => 'Jane Citizen', 'customer_email' => 'jane@example.com', 'passengers' => 'Jane Citizen, Sam Citizen', 'reason' => 'Change of plans', 'phone' => '+674 557 1234', 'notes' => 'We can no longer travel on these dates.', 'admin_link' => 'https://api.napacificbridge.info/admin/refund-requests'],
            ],
            'customers.deletion_request.staff' => [
                'category' => 'Bookings & customers',
                'group' => 'Account deletion',
                'name' => 'Account deletion request (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Tells staff that a customer has asked for their account to be deleted.',
                'trigger' => 'Delete account on the website or in the app',
                'subject' => 'Account deletion request from {{customer_name}}',
                'heading' => 'Account deletion request',
                'body' => "**{{customer_name}}** ({{customer_email}}) asked for their account to be deleted, from the {{platform}}.\n\n**Reason:** {{reason}}",
                'button_label' => 'Open the customer',
                'button_url' => '{{admin_link}}',
                'placeholders' => ['customer_name' => 'Jane Citizen', 'customer_email' => 'jane@example.com', 'platform' => 'app', 'reason' => 'I no longer travel', 'admin_link' => 'https://api.napacificbridge.info/admin/customers'],
            ],
            'system.ops_alert' => [
                'category' => 'System',
                'group' => 'Server monitoring',
                'name' => 'Server alert (staff alert)',
                'audience' => self::STAFF,
                'description' => 'Sent by the server watchdog and the nightly backup when something stops working, and again when it recovers.',
                'trigger' => 'Server watchdog (every 2 minutes) and nightly backup',
                'subject' => '{{label}}: Naoero - {{summary}}',
                'heading' => '{{label}}',
                'body' => "{{message}}\n\n**Server:** {{server}}\n**Time:** {{date}}\n\nThe full history is in Admin > Server Logs.",
                'button_label' => 'Open Server Logs',
                'button_url' => '{{admin_link}}',
                'placeholders' => ['label' => 'Alert', 'summary' => 'website not responding', 'message' => 'The website did not respond twice in a row; the app container was restarted.', 'server' => 'api.napacificbridge.info', 'admin_link' => 'https://api.napacificbridge.info/admin/system-logs'],
            ],
        ];
    }
}
