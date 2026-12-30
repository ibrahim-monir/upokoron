<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Upokoron business configuration
|--------------------------------------------------------------------------
|
| These are DEFAULTS. Anything the store owner can change at runtime lives in
| the `settings` table and is read through SettingsService, which falls back
| to the values here when a key has never been set. Keys under `settings`
| below are seeded into the database by SettingsSeeder.
|
*/

return [

    /*
    | Money and locale. Amounts are stored as DECIMAL and handled as strings
    | via the Money value object -- never as PHP floats.
    */
    'currency' => [
        'code' => env('CURRENCY_CODE', 'BDT'),
        'symbol' => env('CURRENCY_SYMBOL', '৳'),
        'decimals' => 2,
    ],

    /*
    | Timestamps are stored in UTC. This is the timezone the business thinks
    | in: report day boundaries and displayed times both use it.
    */
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Asia/Dhaka'),

    /*
    | Column precision, kept in one place so migrations cannot drift apart.
    | See docs/phase-1-architecture.md section 1.3 for why cost carries six
    | decimals while stock value carries two.
    */
    'precision' => [
        'money' => [15, 2],
        'quantity' => [15, 3],
        'cost' => [15, 6],
    ],

    /*
    | Product import: pulling a product page apart into a draft, and reading a
    | supplier's price list.
    |
    | The caps exist because this is the one place the shop's own server makes
    | requests to an address a user typed. `block_private_hosts` is the
    | important one -- without it "https://<anything>" reaches localhost, the
    | database, and on a cloud host the metadata service that hands out
    | credentials. Turn it off only to import from a machine on your own LAN,
    | and only if every admin is trusted.
    */
    'import' => [
        'timeout' => (int) env('IMPORT_TIMEOUT', 10),
        'connect_timeout' => (int) env('IMPORT_CONNECT_TIMEOUT', 5),
        'max_bytes' => (int) env('IMPORT_MAX_BYTES', 2 * 1024 * 1024),
        'max_redirects' => (int) env('IMPORT_MAX_REDIRECTS', 3),
        'block_private_hosts' => (bool) env('IMPORT_BLOCK_PRIVATE_HOSTS', true),
        'user_agent' => env('IMPORT_USER_AGENT', 'UpokoronBot/1.0 (+product import)'),

        // How many pictures one imported product may pull in. A gallery of
        // twenty near-identical shots is the supplier's problem, not the
        // shop's storage bill.
        'max_images' => (int) env('IMPORT_MAX_IMAGES', 6),

        // Rows one CSV may carry. Past this it is a data migration, and it
        // wants a command with a progress bar rather than a web request.
        'max_csv_rows' => (int) env('IMPORT_MAX_CSV_ROWS', 2000),
    ],

    /*
    | Runtime-editable settings and their factory defaults.
    */
    /*
     * Setting groups the storefront may read without authenticating.
     *
     * Declared once, here. It used to be written out in both SettingsSeeder
     * and SettingsService::configMeta(), and the two drifted: a group seeded
     * public was silently demoted to private the first time anyone saved it
     * through the admin API.
     */
    'public_setting_groups' => ['store', 'pages', 'theme', 'home', 'marketing', 'product', 'faq', 'filters'],

    'settings' => [

        /*
         * Public store identity. Everything in this group is exposed to the
         * storefront without authentication (see SettingsSeeder), because the
         * footer and contact page need it before anyone signs in.
         */
        'store' => [
            'store_name' => 'Upokoron.com',
            'store_tagline' => 'Electronics for everyone',
            'store_description' => 'Genuine electronics and accessories, stocked in Dhaka and '.
                'delivered to your door. Cash on delivery, warranty on every item, and returns '.
                'if something is not right.',
            'store_email' => 'support@upokoron.test',
            'store_phone' => '',
            'store_phone_alt' => '',
            'store_whatsapp' => '',

            /*
             * WhatsApp as the shop's chat support.
             *
             * The number above is the switch: leave it blank and no chat
             * button renders at all, because a support button that opens an
             * empty conversation with nobody is worse than no button. Written
             * however the owner has it -- 01712345678, +880 1712-345678 --
             * and normalised to the international form WhatsApp needs.
             *
             * The greeting is what the customer's message box is already
             * filled with when the chat opens; the page they were on is
             * appended to it, so support does not have to open with "which
             * product?".
             */
            'store_whatsapp_label' => 'Chat with us',
            'store_whatsapp_welcome' => 'Hi! Ask us anything -- we usually reply within a few minutes.',
            'store_whatsapp_greeting' => 'Hello! I have a question.',
            'store_address' => '',

            // Shown next to store_phone in the header top bar. Free text
            // ("9am - 9pm, everyday") rather than structured hours -- a
            // shop's real hours ("closed Fridays except by WhatsApp") rarely
            // fit a rigid schedule picker anyway.
            'store_support_hours' => '',

            // Scrolling announcement strip in the top bar, on the side
            // opposite Order Track / the phone number. One message per line;
            // blank means nothing renders there at all, not an empty bar.
            'store_ticker_text' => '',

            // Which header the storefront renders. 'classic': logo, search,
            // and a Shop/Offers/Contact nav in one bar. 'categories': a
            // support-info top bar, then a plain search bar with no category
            // button, then a two-row category menu -- the primaries, and
            // under them the sub-categories of whichever one the visitor is
            // inside. Both stay in the codebase so this is a one-setting
            // switch, not a rebuild.
            'store_header_style' => 'categories',

            // Falls back to /logo.png in the frontend's public folder when
            // blank, so dropping the file in is enough to brand the site.
            'store_logo' => '',

            // A separate logo for the navy footer, made for a dark surface
            // (e.g. a white wordmark). Blank means the footer reuses
            // store_logo knocked out to solid white.
            'store_logo_footer' => '',

            // Falls back to the static /favicon.svg shipped in the bundle
            // when blank. Swapped in client-side (see useFavicon), since the
            // browser tab icon is set once at page load and cannot come from
            // a build-time file for every store this codebase might run.
            'store_favicon' => '',

            // Social profiles. Blank means "we are not on that platform", and
            // the footer hides the icon rather than linking nowhere.
            'store_facebook' => '',
            'store_youtube' => '',
            'store_instagram' => '',
            'store_tiktok' => '',
        ],

        /*
         * Brand colours, applied to the storefront AND the admin panel at
         * runtime.
         *
         * Only four are stored. Every shade the interface actually uses is
         * derived from these in the browser, because a palette is a system,
         * not a list: asking an owner to pick eleven blues by hand is how a
         * theme ends up with steps that do not belong to the same ramp.
         *
         * Public, so the storefront can paint itself before anyone signs in.
         */
        'theme' => [
            // The colour of everything you are meant to press.
            'theme_primary' => '#0082FB',
            // Its pressed/hover partner, and the darker end of the ramp.
            'theme_primary_dark' => '#0064E0',
            // The page behind the content.
            'theme_background' => '#F1F5F8',
            // Footer and admin chrome.
            'theme_dark' => '#1C2B33',

            // The bar carrying the logo, search and account links. Its own
            // colour rather than theme_dark's, because a storefront header
            // and an admin sidebar are not asking to look like each other.
            // Text on it is picked from its brightness, so a light choice
            // here does not leave white links on a pale bar.
            'theme_header' => '#EFCDD6',
        ],

        /*
         * The home page category strip.
         *
         * Public, because the home page is the first thing a visitor sees
         * and it must render without waiting on a sign-in.
         */
        'home' => [
            'home_categories_enabled' => true,
            'home_categories_title' => 'Shop by category',

            // How each category is drawn: 'circle' (image in a round frame),
            // 'card' (image over a labelled panel), or 'tile' (compact row,
            // no image -- the honest choice for a shop that has not
            // photographed its categories yet).
            'home_categories_style' => 'circle',

            'home_trending_enabled' => true,
            'home_trending_title' => 'Trending right now',

            // How far back "right now" reaches when ranking by sales.
            'home_trending_days' => 30,
        ],

        /*
         * Third-party site verification and analytics. Public, because the
         * codes have to render into every storefront page's <head> --
         * including for a visitor who has never signed in -- to actually
         * verify or track anything.
         */
        'marketing' => [
            // The "content" value of a <meta name="google-site-verification">
            // tag, exactly as Search Console's "HTML tag" method shows it --
            // not the whole tag, just the value, so a pasted full tag doesn't
            // silently double the wrapping quotes.
            'google_site_verification' => '',

            // A GA4 Measurement ID (G-XXXXXXXXXX). Loads the standard gtag.js
            // snippet when set; nothing is added to the page when blank.
            'google_analytics_id' => '',

            // Freeform code for anything the two fields above don't cover --
            // a Facebook Pixel, a chat widget, a verification snippet from
            // some other service. Rendered as-is: header at the end of
            // <head>, footer at the end of <body>, on every storefront page.
            'custom_header_scripts' => '',
            'custom_footer_scripts' => '',
        ],

        /*
         * Who hears about an order, and how. NOT public: the SMS key is a
         * secret, so this group never reaches the storefront.
         *
         * Emails go out through the mail settings in .env. SMS goes through
         * a BulkSMSBD-style gateway (see SmsService) and stays off until a
         * key is entered and SMS is switched on. SMS is sent per event, so a
         * shop can text only the moments a customer needs to act on.
         */
        'notifications' => [
            'notify_admin_new_order' => true,
            'notify_admin_email' => '',
            'notify_customer_email' => true,

            'sms_enabled' => false,
            'sms_api_url' => 'https://bulksmsbd.net/api/smsapi',
            'sms_api_key' => '',
            'sms_sender_id' => '',

            'sms_on_placed' => true,
            'sms_on_confirmed' => true,
            'sms_on_shipped' => true,
            'sms_on_out_for_delivery' => false,
            'sms_on_delivered' => false,
            'sms_on_cancelled' => true,
        ],

        /*
         * The product page.
         *
         * Public, because the storefront renders it for visitors who have
         * not signed in.
         */
        'product' => [
            'product_pairs_title' => 'People Buy It With',
        ],

        /*
         * The FAQ block on the contact page. The questions themselves live
         * in their own table; only the framing is a setting.
         */
        'faq' => [
            'faq_title' => 'Frequently asked questions',
            'faq_intro' => 'Got a question? These come up most often.',
        ],

        /*
         * Footer content pages.
         *
         * Privacy and terms are empty on purpose: a legal document has to
         * describe what this specific shop actually does, and shipping
         * invented legal text would be worse than shipping none. The owner
         * writes them in Settings; until then each page says so plainly.
         *
         * About is the exception, and the ownership notice is why. An empty
         * notice is not a blank waiting to be filled -- it is the statement
         * not being made, on the one page a customer goes looking for it.
         * So it ships written, in both languages, and the owner edits the
         * wording rather than starting from nothing.
         */
        'pages' => [
            'about_intro' => 'Upokoron.com is an online electronics shop working out of Dhaka. '.
                'We stock the small, practical parts that keep everyday electronics running -- '.
                'batteries, wires, connectors, chargers, cables, bulbs, earbuds and speakers -- '.
                "and we deliver them across Bangladesh.\n\n".
                'The name is the promise. Upokoron means the parts a thing is made of: the piece '.
                "you actually need, in stock, at a price you can check before you order.\n\n".
                'We keep real stock counts instead of taking orders for what we do not have. The '.
                'price you see is the price at checkout, and you can pay cash when the parcel '.
                "reaches your hand.\n\n".
                'We are a small team and we are new at this. If something arrives wrong, tell us '.
                '-- we would rather fix an order than win an argument.',

            'about_intro_bangla' => 'Upokoron.com ঢাকা থেকে পরিচালিত একটি অনলাইন ইলেকট্রনিক্স দোকান। '.
                'দৈনন্দিন ইলেকট্রনিক্স সচল রাখতে যে ছোট ছোট যন্ত্রাংশ দরকার হয় — ব্যাটারি, তার, কানেক্টর, '.
                "চার্জার, ক্যাবল, বাল্ব, ইয়ারবাড, স্পিকার — আমরা সেগুলো স্টকে রাখি এবং সারা বাংলাদেশে পৌঁছে দিই।\n\n".
                'নামটাই আমাদের প্রতিশ্রুতি। উপকরণ মানে যা দিয়ে জিনিসটা তৈরি — আপনার ঠিক যেটা প্রয়োজন, '.
                "সেটাই স্টকে, আর দামটা অর্ডার করার আগেই দেখে নিতে পারবেন।\n\n".
                'যা আমাদের কাছে নেই, তার অর্ডার আমরা নিই না — স্টকের হিসাব সত্যি রাখি। যে দাম দেখছেন, '.
                "চেকআউটেও সেই দাম, আর পণ্য হাতে পেয়ে নগদে দাম পরিশোধ করার সুযোগ আছে।\n\n".
                'আমরা ছোট একটি দল, আর এই কাজে আমরা নতুন। কিছু ভুল হলে আমাদের জানান — তর্ক জেতার চেয়ে '.
                'অর্ডারটা ঠিক করে দেওয়াই আমাদের কাছে জরুরি।',

            'about_notice' => 'Upokoron.com began trading in 2026 as a new and independent '.
                'business. We have no connection -- of ownership, management, or liability -- to '.
                'anyone who ran this business before us. Orders, payments, dues, warranties or '.
                'promises made by any earlier operator are not ours, and we are not able to act '.
                'on them. Everything you buy from Upokoron.com from 2026 onwards is ours, and we '.
                'stand behind it.',

            'about_notice_bangla' => 'Upokoron.com ২০২৬ সাল থেকে সম্পূর্ণ নতুন ও স্বতন্ত্র প্রতিষ্ঠান '.
                'হিসেবে ব্যবসা শুরু করেছে। আমাদের আগে যাঁরা এই ব্যবসা পরিচালনা করেছেন, তাঁদের সঙ্গে '.
                'মালিকানা, পরিচালনা বা দায়দায়িত্ব — কোনো দিক থেকেই আমাদের সম্পর্ক নেই। পূর্ববর্তী কোনো '.
                'পরিচালকের নেওয়া অর্ডার, লেনদেন, পাওনা, ওয়ারেন্টি বা প্রতিশ্রুতির দায় আমাদের নয় এবং '.
                'সেসব বিষয়ে আমাদের কিছু করার সুযোগ নেই। ২০২৬ সাল থেকে Upokoron.com থেকে আপনি যা '.
                'কিনবেন, তার সম্পূর্ণ দায়িত্ব আমাদের।',

            'page_privacy' => '',
            'page_privacy_bangla' => '',
            'page_terms' => '',
            'page_terms_bangla' => '',
        ],

        /*
         * The category page's sidebar filters.
         *
         * Each one is a switch rather than a fixed list, because which
         * filters help depends on the catalogue. A shop selling one brand
         * has no use for a brand filter, and a shop whose prices are all
         * within a hundred taka of each other has no use for a price one --
         * in both cases the filter is a control that cannot change the
         * result, which is worse than no control.
         *
         * A block also hides itself when there is nothing to put in it, so
         * these say "never show this", not "show it if it has something".
         */
        'filters' => [
            'show_category_filter' => true,
            'show_sort_filter' => true,
            'show_price_filter' => true,
            'show_rating_filter' => true,
        ],

        'sales' => [
            // When revenue and COGS hit the ledger: 'shipped' or 'delivered'.
            // Default 'delivered' -- see architecture section 1.8 for why
            // confirmation-time recognition overstates sales in a COD market.
            'revenue_recognition_point' => 'delivered',

            // Minutes an unpaid online order may hold stock before its
            // reservation is released. COD orders reserve indefinitely.
            'reservation_ttl_minutes' => 30,

            // Days after delivery before a return can no longer be requested,
            // and before affiliate commission becomes payable.
            'return_window_days' => 7,

            'allow_guest_checkout' => true,
            'min_order_amount' => '0.00',
        ],

        'inventory' => [
            'allow_negative_stock' => false,
            'low_stock_alert' => true,
        ],

        // Setting keys are globally unique, not scoped by group -- the group
        // is only for arranging the settings screen. So keys carry their own
        // prefix where a bare name would collide across groups.
        'rewards' => [
            'rewards_enabled' => true,

            // Shows an "Earn N points" line on the storefront product page.
            // Off on its own switch: a shop may run the program quietly
            // (still crediting purchases) without advertising it yet.
            'show_points_on_product_page' => true,

            // Earning. A purchase is bucketed into units of
            // 'earning_unit_bdt' taka, and each whole unit earns
            // 'points_per_hundred' points. The second key keeps its old name
            // for the settings already in customers' databases; it has never
            // meant "per hundred", which is exactly why the amount it is per
            // had to stop being a constant in the code.
            'earning_unit_bdt' => 20, // Taka spent per earning unit.
            'points_per_hundred' => 1, // Points earned per unit (delivered orders).
            'review_points' => 10, // Points per approved product review.
            'profile_completion_points' => 50, // One-time bonus once name, phone and birthday are all on file.
            'birthday_points' => 200, // Awarded once a year, on the customer's birthday.

            // Redemption.
            'redemption_rate' => '1.00', // BDT discount per point spent.
            'min_redeem_points' => 50, // Smallest redemption a checkout will accept.
            'max_redeem_points' => 200, // Largest redemption a single order will accept.
            'max_redeem_percent_of_order' => 20, // Discount from points capped at this % of the cart subtotal.
            'expiry_days' => 365, // Points not spent within this many days of being earned expire, oldest first.

            // Not surfaced on the rewards settings screen yet -- kept for a
            // future referral feature.
            'referral_points' => 200,
        ],

        'affiliate' => [
            'affiliate_enabled' => true,
            'default_commission_type' => 'percentage',
            'default_commission_rate' => '5.00',
            'cookie_days' => 30,
            'min_payout_amount' => '500.00',
        ],

        'tax' => [
            'tax_enabled' => false,
            'tax_rate' => '0.00',
            'prices_include_tax' => false,
        ],

        // Wholesale/reseller system switches (Admin > trade settings).
        // Not public: the storefront reads the flags from trade/me.
        'trade' => [
            'trade_reseller_enabled' => true,
            'trade_stock_model_enabled' => true,
            'trade_dropship_model_enabled' => true,
            'trade_min_withdrawal' => '500',
            'trade_earning_release_days' => 7,
            // Invitation-only pilot: public reseller registration closed by default.
            'trade_reseller_registration_open' => false,
        ],
    ],

    /*
    | Document number formats. Consumed by DocumentNumberService, which
    | allocates numbers under a row lock so concurrent requests cannot
    | collide. reset: none | yearly | monthly
    | format: standard (PREFIX-period-number) | compact (MMYYnumber, monthly reset only)
    */
    'sequences' => [
        // e.g. 08260001 for the first order of August 2026 -- short enough
        // to read out over the phone, which "ORD-2026-000001" was not.
        'order' => ['prefix' => 'ORD', 'padding' => 4, 'reset' => 'monthly', 'format' => 'compact'],
        'purchase' => ['prefix' => 'PUR', 'padding' => 5, 'reset' => 'yearly'],
        'purchase_receipt' => ['prefix' => 'PRC', 'padding' => 5, 'reset' => 'yearly'],
        'purchase_return' => ['prefix' => 'PRT', 'padding' => 5, 'reset' => 'yearly'],
        'order_return' => ['prefix' => 'RET', 'padding' => 5, 'reset' => 'yearly'],
        'refund' => ['prefix' => 'REF', 'padding' => 5, 'reset' => 'yearly'],
        'journal_entry' => ['prefix' => 'JV', 'padding' => 6, 'reset' => 'yearly'],
        'expense' => ['prefix' => 'EXP', 'padding' => 5, 'reset' => 'yearly'],
        'income' => ['prefix' => 'INC', 'padding' => 5, 'reset' => 'yearly'],
        'stock_adjustment' => ['prefix' => 'ADJ', 'padding' => 5, 'reset' => 'yearly'],
        'payment' => ['prefix' => 'PAY', 'padding' => 6, 'reset' => 'yearly'],
        'affiliate_payout' => ['prefix' => 'APO', 'padding' => 5, 'reset' => 'yearly'],
        'customer' => ['prefix' => 'CUS', 'padding' => 6, 'reset' => 'none'],
        'supplier' => ['prefix' => 'SUP', 'padding' => 5, 'reset' => 'none'],
    ],

    /*
    | Supply Sync API: shared stock with the Upokoron Supply System
    | (wholesale). The token is a dedicated machine credential, separate
    | from any admin login. Empty means the API is disabled (503) -- the
    | safe default until the owner deliberately enables sync.
    */
    'supply_sync' => [
        'token' => env('SUPPLY_SYNC_TOKEN', ''),
    ],

    /*
    | Models excluded from automatic audit logging (high-volume, low-value).
    */
    'audit' => [
        'enabled' => true,
        'ignore_attributes' => ['password', 'remember_token', 'updated_at'],
    ],
];
