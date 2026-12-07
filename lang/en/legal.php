<?php

/*
 * Privacy policy (resources/views/pages/privacy) & terms of use (pages/terms).
 * :licence, :licence_url, :osm_licence, :attribution and :email are filled in by the views
 * from config/altaroam.php (open_data, legal) so the pages and the open data API agree.
 */
return [
    'kicker' => 'ALTA ROAM LEGAL',
    'contact_title' => 'CONTACT',
    'contact_button' => 'GO TO THE CONTACT PAGE →',
    'contact_email' => 'Email: :email',
    'operator' => 'Data controller: :operator',
    'updated' => 'Last updated: 30 November 2026',

    'privacy' => [
        'meta_title' => 'Privacy Policy',
        'title' => 'PRIVACY POLICY',
        'intro' => 'Your privacy matters to us. This page explains what data we keep, why, for how long, who we share it with and what rights you have under the General Data Protection Regulation (GDPR).',
        'collect' => [
            'title' => 'WHAT DATA WE COLLECT',
            'text' => 'We only collect what the feature you use needs in order to work. You give us data when you:',
            'icons' => [
                ['👤', "create\nan account"],
                ['🥾', "publish routes,\nhikes or photos"],
                ['🏠', "request a stay\nor sign up for an event"],
                ['✉', "contact us or join\nthe newsletter"],
            ],
            'bottom' => 'We do not sell data, we do not use advertising cookies and we do not build advertising profiles.',
        ],
        'cards' => [
            [
                'title' => "ACCOUNT\n& PROFILE",
                'icon' => '👤',
                'text' => [
                    'For your account we keep your username, email and password (stored hashed, never in plain text).',
                    'Anything you add to your profile (display name, bio, photo, public email, social links) appears on your public profile (Explorer Passport). Your account email is never shown publicly.',
                ],
            ],
            [
                'title' => "ROUTES, HIKES\n& PHOTOS",
                'icon' => '🥾',
                'text' => [
                    'Routes, public hike logs, ratings, photos and trail condition reports are shown publicly with your display name. You can keep a hike log private.',
                    'If a photo carries a GPS position, we use it to show the photo on the route map. Before publishing, we remove all metadata (EXIF) from the photo file itself.',
                    'A location you attach to a trail report is published only after our team approves the report.',
                ],
            ],
            [
                'title' => 'SHARE MY HIKE',
                'icon' => '🧭',
                'text' => [
                    'When you share a hike plan we keep what you enter: start and return time, group size, contact name and notes.',
                    'Only people with the link can see the plan. We never send it to anyone automatically. Plans are deleted automatically after 30 days.',
                ],
            ],
            [
                'title' => "REFUGES, EVENTS\n& PARTNERS",
                'icon' => '🏠',
                'text' => [
                    'We pass a stay request (name, email, phone, dates, people, message) to the refuge or its manager so they can reply to you.',
                    'An event sign-up (name, email, optional phone, spots) is visible to the event organiser.',
                    'Only the AltaRoam team reads partner applications. When you click a partner\'s link we only count that a click happened.',
                    'For these forms and the contact form we keep your IP address to protect against abuse and spam.',
                ],
            ],
            [
                'title' => "EMAILS\n& NEWSLETTER",
                'icon' => '✉',
                'text' => [
                    'We email you about things you did (confirmations, event reminders, content approved or rejected). If you asked for them, we also send alerts about regions you follow and warnings for routes you saved.',
                    'You can turn alerts off in your profile or with the unsubscribe link in every email. The newsletter only goes to people who signed up, and you can leave at any time.',
                ],
            ],
            [
                'title' => "COOKIES &\nON-DEVICE STORAGE",
                'icon' => '🍪',
                'text' => ['We only use what the site needs to work, so we do not ask for cookie consent:'],
                'list' => [
                    'a session and login cookie (and "remember me")',
                    'a security cookie for forms (CSRF)',
                    'storage on your device for offline routes, trip drafts and your preferences (these never leave your device)',
                ],
                'after' => ['For visitor statistics we use anonymous, cookie-free counting that does not identify visitors.'],
            ],
            [
                'title' => 'THIRD-PARTY SERVICES',
                'icon' => '⌘',
                'text' => ['Some features make your browser load data from third parties, which see your IP address:'],
                'list' => [
                    'maps: OpenFreeMap (map tiles) and Amazon Web Services (terrain relief)',
                    'embedded Facebook, Instagram and YouTube posts, only on pages that contain them',
                ],
                'after' => [
                    'Weather forecasts come from Open-Meteo and map data from OpenStreetMap. Our own server requests these using only route coordinates, with none of your data.',
                    'Hosting and email delivery are handled by providers who process data only on our behalf.',
                ],
            ],
            [
                'title' => "LEGAL BASIS\n& RETENTION",
                'icon' => '⚖',
                'text' => ['We process data:'],
                'list' => [
                    'to provide the service you ask for (account, requests, sign-ups)',
                    'with your consent (newsletter, alerts, forms with a consent box), which you can withdraw',
                    'for our legitimate interests (security, abuse prevention, content moderation)',
                ],
                'after' => ['We keep account data for as long as the account exists. "Share my hike" plans are kept for 30 days. Requests, messages and sign-ups are kept as long as needed to handle them and to meet any legal obligations.'],
            ],
            [
                'title' => "OPEN DATA\n& EMBEDS",
                'icon' => '🗂',
                'text' => [
                    'Public content (routes, refuges, regions, water points, with the author\'s display name) is also available through the open data API and map embeds, under the :licence licence.',
                    'Emails, phone numbers, private hikes, requests and anything else that is not public are never included.',
                ],
            ],
            [
                'title' => 'DATA SECURITY',
                'icon' => '🛡',
                'text' => [
                    'Connections to the site are encrypted (HTTPS) and passwords are stored hashed. Access to data is limited to the team members who need it, and we keep backups.',
                    'The site is not intended for children under 15 without the consent of a parent or guardian.',
                ],
            ],
            [
                'title' => 'YOUR RIGHTS',
                'icon' => '👥',
                'text' => ['At any time you can ask us to:'],
                'list' => [
                    'give you access to your data and a copy of it (portability)',
                    'correct or delete it, together with your account',
                    'restrict or stop processing it',
                    'withdraw your consent (for example the newsletter)',
                ],
                'after' => ['We reply within one month. You can also complain to the Hellenic Data Protection Authority (www.dpa.gr).'],
            ],
        ],
        'contact_text' => 'For anything about your personal data, or to use your rights, contact us through the contact page or at the email below.',
    ],

    'terms' => [
        'meta_title' => 'Terms of Use',
        'title' => 'TERMS OF USE',
        'intro' => 'By using AltaRoam (the website, the app, the open data API and embeds) you accept the following terms.',
        'usage' => [
            'title' => 'USING THE PLATFORM',
            'text' => [
                'AltaRoam is a community-built platform for sharing knowledge about hiking and the outdoors in Greece, and for promoting them.',
                'Use it with respect for the community, the natural environment, local people and other visitors.',
            ],
        ],
        'cards' => [
            [
                'title' => 'YOUR ACCOUNT',
                'icon' => '👤',
                'text' => [
                    'Give accurate details and keep your password safe. You are responsible for what happens through your account.',
                    'We may suspend or close accounts that break these terms.',
                ],
            ],
            [
                'title' => 'ROUTES, GPX & WEATHER',
                'icon' => '🗺',
                'text' => [
                    'Routes, GPX files, weather forecasts, warnings and trail status are information, not guarantees. Trails change, forecasts can be wrong, and some data comes from third parties or the community.',
                    'Always check conditions on the ground and decide for yourself whether a route suits you.',
                ],
            ],
            [
                'title' => 'SAFETY IN THE MOUNTAINS',
                'icon' => '⛰',
                'text' => [
                    'Hiking, mountaineering and outdoor activities carry risks. Everyone is responsible for their own safety and preparation.',
                    '"Share my hike" is a tool for keeping your own people informed. It is not an emergency service and nobody monitors it. In an emergency, call 112.',
                ],
            ],
            [
                'title' => 'YOUR CONTENT',
                'icon' => '📷',
                'text' => [
                    'What you publish (routes, GPX, photos, texts, reports) stays yours. Only publish content you have the right to share.',
                    'By publishing, you allow AltaRoam to display, translate and technically adapt it. You also allow AltaRoam to make it available, with your name, under the :licence licence through the open data API and embeds.',
                    'Content is reviewed before or after publication. We may edit or remove it when it breaks these terms or is inaccurate.',
                ],
            ],
            [
                'title' => 'COMMUNITY RULES',
                'icon' => '🤝',
                'text' => ['Not allowed:'],
                'list' => [
                    'illegal, abusive or misleading content',
                    'other people\'s personal details without their consent',
                    'advertising and spam',
                    'directions that encourage dangerous or unlawful access (for example to closed or protected areas)',
                ],
                'after' => ['If you see something inappropriate, report it and we will review it.'],
            ],
            [
                'title' => 'REFUGES & EVENTS',
                'icon' => '🏠',
                'text' => [
                    'A stay request is not a booking. Availability, prices and confirmation are arranged directly with the refuge.',
                    'Events are run by the organisers named on them, who are responsible for them. You take part at your own risk.',
                ],
            ],
            [
                'title' => 'LOCAL PARTNERS',
                'icon' => '🧺',
                'text' => [
                    'Sponsored listings are marked as such. Listing a business does not mean we guarantee its services.',
                    'Any transaction is directly between you and the business.',
                ],
            ],
            [
                'title' => 'OPEN DATA',
                'icon' => '🗂',
                'text' => [
                    'You may reuse data from the open data API and embeds, including commercially, under the :licence licence (:licence_url), crediting ":attribution".',
                    'Data from OpenStreetMap is available under the :osm_licence licence and requires the credit "© OpenStreetMap contributors".',
                    'Keep to the usage limits on the developers page. The AltaRoam name and logo are not covered by these licences.',
                ],
            ],
            [
                'title' => 'INTELLECTUAL PROPERTY',
                'icon' => '©',
                'text' => [
                    'The AltaRoam design, name and logo belong to AltaRoam.',
                    'Outside the open data, republishing content needs its creator\'s permission and a credit to the source.',
                ],
            ],
            [
                'title' => 'EXTERNAL LINKS',
                'icon' => '↗',
                'text' => ['The platform contains links to, and embedded content from, third parties. We are not responsible for their content or policies.'],
            ],
            [
                'title' => 'LIABILITY',
                'icon' => '⚠',
                'text' => [
                    'As far as the law allows, AltaRoam is not liable for accidents, injuries, losses or damage arising from use of information on the platform. Nor is it liable for interruptions to the service.',
                    'This does not limit rights the law gives you that cannot be excluded.',
                ],
            ],
            [
                'title' => 'CHANGES & GOVERNING LAW',
                'icon' => '⚙',
                'text' => [
                    'When we change these terms we publish the new version here with a new date. We email members about significant changes.',
                    'These terms are governed by Greek law.',
                ],
            ],
        ],
        'contact_text' => 'If you have any questions about these terms, contact us through the contact page or at the email below.',
    ],
];
