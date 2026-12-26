<?php

/*
 * Every piece of wording an administrator can change on the public site, and what
 * it says until someone changes it. This file draws the editor under Admin, Website,
 * checks what is saved, and is the fallback for anything never edited.
 *
 * A section with "fixed" always shows, in place. Others can be hidden and moved.
 * A field may be left empty only when it is "optional".
 */
$text = fn (string $label, string $default, array $more = []): array => ['label' => $label, 'type' => 'text', 'default' => $default, ...$more];
$area = fn (string $label, string $default, array $more = []): array => ['label' => $label, 'type' => 'area', 'default' => $default, ...$more];
$list = fn (string $label, string $item, array $fields, array $default): array => ['label' => $label, 'type' => 'list', 'item' => $item, 'fields' => $fields, 'default' => $default];
$optional = ['optional' => true];
$pairs = ['title' => $text('Title', ''), 'text' => $area('Text', '')];
$seo = fn (string $title, string $description): array => ['label' => 'Search engines', 'fixed' => true, 'fields' => [
    'title' => $text('Page title', $title, ['help' => 'Shown in search results and the browser tab. Up to 65 characters.']),
    'description' => $area('Description', $description, ['help' => 'About 150 characters. Search engines cannot show formatting.', 'plain' => true]),
]];
$intro = fn (string $heading, string $lead): array => ['label' => 'Heading', 'fixed' => true, 'fields' => ['heading' => $text('Heading', $heading), 'text' => $area('Introduction', $lead)]];
$link = ['label' => 'Link', 'type' => 'link', 'default' => ''];
$links = fn (array $rows): array => $list('Links', 'link', ['label' => $text('Words shown', ''), 'url' => $link], array_map(fn (array $row): array => ['label' => $row[0], 'url' => $row[1]], $rows));
$column = fn (string $label, string $title, array $rows, bool $hidden = false): array => ['label' => $label, 'hidden' => $hidden, 'fields' => ['title' => $text('Column heading', $title, ['optional' => $hidden]), 'links' => $links($rows)]];

return [
    'home' => ['label' => 'Homepage', 'url' => '/', 'sections' => [
        'hero' => ['label' => 'Top of the page', 'fixed' => true, 'fields' => [
            'headline' => $text('Headline', 'Find the Right Therapist for Your Journey.'),
            'text' => $area('Supporting text', 'Connect with qualified therapists and wellness professionals across South Africa. Explore specialists, compare services and find the support that suits your needs.'),
            'image' => ['label' => 'Picture', 'type' => 'image', 'default' => '', 'optional' => true, 'help' => 'Shown beside the headline on wide screens, in place of the winding path.'],
        ]],
        'featured' => ['label' => 'Featured therapists', 'fields' => ['heading' => $text('Heading', 'Featured therapists'), 'text' => $area('Text', 'These practitioners pay for this position. Every one is listed in the ordinary results too.')], 'help' => 'Paid positions must stay clearly described as paid.'],
        'concerns' => ['label' => 'Popular concerns', 'fields' => ['heading' => $text('Heading', 'What brings you here?')], 'help' => 'The tiles are the specialisations marked Popular.'],
        'professions' => ['label' => 'Professions', 'fields' => ['heading' => $text('Heading', 'Browse by profession'), 'text' => $area('Text', 'Several professions can help with the same concern. What differs is their training, what they may do and where they are registered.', $optional)]],
        'medical_aid' => ['label' => 'Medical aid', 'fields' => ['heading' => $text('Heading', 'Search by medical aid, down to your plan'), 'text' => $area('Text', 'A therapist who accepts a scheme may not accept every plan or network on it. Choose your scheme and plan, and see who has confirmed they accept it.'), 'button' => $text('Button', 'Search by medical aid')]],
        'online' => ['label' => 'Online therapists', 'fields' => ['heading' => $text('Heading', 'Online therapists'), 'text' => $area('Text', 'Video or telephone sessions, wherever you are in the country.', $optional)]],
        'in_person' => ['label' => 'Face-to-face therapists', 'fields' => ['heading' => $text('Heading', 'Face-to-face therapists'), 'text' => $area('Text', 'Rooms, clinics and hospitals, with parking and access details.', $optional)]],
        'places' => ['label' => 'Provinces and specialisations', 'fields' => ['heading' => $text('Heading above provinces', 'Find someone near you'), 'specialisations' => $text('Heading above specialisations', 'Popular specialisations')]],
        'steps' => ['label' => 'How it works', 'fields' => ['heading' => $text('Heading', 'How Therapista works'), 'items' => $list('Steps', 'step', $pairs, [
            ['title' => 'Search for what matters to you', 'text' => 'Filter by concern, place, fee, language, and your medical aid plan.'],
            ['title' => 'Compare real profiles', 'text' => 'See registrations, services, fees and how each one is offered before you decide.'],
            ['title' => 'Get in touch directly', 'text' => 'Send an enquiry, or book an open time with practitioners who offer online booking.'],
        ])]],
        'reasons' => ['label' => 'Why use Therapista', 'fields' => ['heading' => $text('Heading', 'Why use Therapista?'), 'items' => $list('Reasons', 'reason', $pairs, [
            ['title' => 'Credentials you can check', 'text' => 'We check registrations before we show a verified badge, and we show the council number so you can look it up yourself.'],
            ['title' => 'Fees before you call', 'text' => 'Practitioners list what each service costs, online and face-to-face.'],
            ['title' => 'Payment never decides the order', 'text' => 'Results are ranked by how well they fit your search. Paid positions are always labelled.'],
            ['title' => 'Private by design', 'text' => 'You do not need an account to search or enquire, and your message goes only to the practitioner you choose.'],
        ])]],
        'custom' => ['label' => 'Your own section', 'hidden' => true, 'help' => 'Hidden until you switch it on. Use it for a campaign, a partner or news.', 'fields' => [
            'heading' => $text('Heading', '', $optional), 'body' => ['label' => 'Text', 'type' => 'markdown', 'default' => '', 'optional' => true],
            'image' => ['label' => 'Picture', 'type' => 'image', 'default' => '', 'optional' => true], 'button' => $text('Button', '', $optional), 'url' => [...$link, 'label' => 'Button link', 'optional' => true],
        ]],
        'practitioners' => ['label' => 'Invitation to practitioners', 'fields' => ['heading' => $text('Heading', 'Let the right clients find your practice'), 'text' => $area('Text', 'Show your registration, services, fees and the exact medical aid plans you accept. Receive enquiries, or let clients book open times. We take no commission on your sessions.'), 'button' => $text('Button', 'List your practice')]],
        'faqs' => ['label' => 'Common questions', 'fields' => ['heading' => $text('Heading', 'Common questions')], 'help' => 'The questions are under Pages and guides, Frequently asked questions.'],
        'articles' => ['label' => 'Guides', 'fields' => ['heading' => $text('Heading', 'Guides for getting started')]],
        'knowledge' => ['label' => 'Articles from the Knowledge Hub', 'fields' => ['heading' => $text('Heading', 'Insights from practitioners')], 'help' => 'Hidden until you choose articles under Articles, Featured positions, Therapista homepage.'],
        'newsletter' => ['label' => 'Newsletter', 'fields' => ['heading' => $text('Heading', 'New guides by email'), 'text' => $area('Text', 'Practical articles about therapy and medical aid, about once a month.')]],
        'seo' => $seo('Find a Therapist in South Africa | Therapista', 'Find psychologists, counsellors, social workers and other therapists across South Africa. Search by location, specialisation, fee and medical aid plan, online or face-to-face.'),
    ]],

    'search' => ['label' => 'Find a therapist', 'url' => '/therapists', 'sections' => [
        'intro' => ['label' => 'Heading', 'fixed' => true, 'fields' => ['heading' => $text('Heading', 'Find a therapist'), 'text' => $area('Introduction', '', $optional)]],
        'seo' => $seo('Find a Therapist in South Africa | Therapista', 'Compare psychologists, counsellors, social workers and other therapists by location, fee, consultation mode and medical aid plan.'),
    ]],
    'online' => ['label' => 'Online therapy', 'url' => '/online-therapy', 'sections' => [
        'intro' => $intro('Online therapists in South Africa', 'Meet by video or telephone from wherever you are. Each practitioner shows which services they offer online, what they cost and how the session works.'),
        'seo' => $seo('Online therapists in South Africa | Therapista', 'Online therapists in South Africa. Compare fees, medical aid and how each session works, and contact the practitioner directly.'),
    ]],
    'in_person' => ['label' => 'Face-to-face therapy', 'url' => '/face-to-face-therapy', 'sections' => [
        'intro' => $intro('Face-to-face therapists in South Africa', 'Practitioners who see clients at their rooms, a clinic or a hospital, with parking and accessibility details for each address.'),
        'seo' => $seo('Face-to-face therapists in South Africa | Therapista', 'Face-to-face therapists in South Africa. Compare fees, medical aid and practice details, and contact the practitioner directly.'),
    ]],
    'medical_aid' => ['label' => 'Medical aid', 'url' => '/medical-aid', 'sections' => [
        'intro' => $intro('Find a therapist who accepts your medical aid plan', 'Accepting a scheme does not always mean accepting every plan or network. Add your plan to see only practitioners who confirmed it.'),
        'open' => ['label' => 'Open schemes', 'fixed' => true, 'fields' => ['heading' => $text('Heading', 'Open schemes'), 'text' => $area('Text', 'Anyone may join these.', $optional)]],
        'restricted' => ['label' => 'Restricted schemes', 'fixed' => true, 'fields' => ['heading' => $text('Heading', 'Restricted schemes'), 'text' => $area('Text', 'For members of a particular employer, profession or union.', $optional)]],
        'seo' => $seo('Therapists That Accept Your Medical Aid | Therapista', 'Search for therapists by medical scheme and plan, including Discovery Health, Bonitas, GEMS, Momentum, Bestmed, Medihelp, Medshield and Fedhealth.'),
    ]],
    'specialisations' => ['label' => 'Specialisations', 'url' => '/specialisations', 'sections' => [
        'intro' => $intro('Specialisations', 'Browse by what you are dealing with, the approach you prefer or who the support is for. Practitioners from different professions may work with the same concern.'),
        'seo' => $seo('Therapy Specialisations | Therapista', 'Browse every concern, therapy approach and client group covered by practitioners on Therapista, from anxiety and trauma to CBT, EMDR and play therapy.'),
    ]],
    'match' => ['label' => 'Help me choose', 'url' => '/find-your-match', 'sections' => [
        'intro' => $intro('Help me choose', 'Three short steps about practical things. Skip anything you like. We do not store your answers.'),
        'results' => ['label' => 'Results', 'fixed' => true, 'fields' => ['heading' => $text('Heading', 'Practitioners who may suit you'), 'text' => $area('Text', 'These match the practical answers you gave. This is not a diagnosis or clinical advice, and we did not store your answers.')]],
        'seo' => $seo('Help Me Find a Therapist | Therapista', 'Answer a few practical questions and see practitioners who suit your needs, budget and medical aid.'),
    ]],
    'join' => ['label' => 'Join as a therapist', 'url' => '/join', 'sections' => [
        'hero' => ['label' => 'Top of the page', 'fixed' => true, 'fields' => ['heading' => $text('Headline', 'Be found by the clients you can help'), 'text' => $area('Supporting text', 'Therapista brings together psychologists, counsellors, social workers and other therapists across South Africa. You set your fees and keep all of them.'), 'button' => $text('Button', 'Create your profile')]],
        'steps' => ['label' => 'Steps', 'fields' => ['heading' => $text('Heading', 'From sign-up to your first enquiry'), 'items' => $list('Steps', 'step', $pairs, [
            ['title' => 'Create your account', 'text' => 'Choose your profession and tell us who you are registered with.'],
            ['title' => 'Build your profile', 'text' => 'Add your services, fees, locations, medical aid plans and how you work.'],
            ['title' => 'Send your documents', 'text' => 'Our team checks your registration and qualifications.'],
            ['title' => 'Go live', 'text' => 'Clients can find you and get in touch directly.'],
        ])]],
        'packages' => ['label' => 'Packages', 'fields' => ['heading' => $text('Heading', 'Packages'), 'text' => $area('Text', 'Your package decides which tools you have. It never changes your place in the search results.')], 'help' => 'Names, prices and features are under Admin, Packages.'],
        'faqs' => ['label' => 'Questions', 'fields' => ['heading' => $text('Heading', 'Questions from practitioners')]],
        'seo' => $seo('List Your Practice on Therapista', 'Create a professional profile, choose the medical aid plans you accept and receive enquiries or online bookings. No commission on your consultations.'),
    ]],
    'resources' => ['label' => 'Resources', 'url' => '/resources', 'sections' => [
        'intro' => $intro('Resources', 'Plain guides to finding and starting therapy in South Africa. They are general information and do not replace advice from a practitioner.'),
        'seo' => $seo('Mental Health and Therapy Resources | Therapista', 'Plain guides to choosing a therapist, online and face-to-face therapy, medical aid and your first session.'),
    ]],
    'articles' => ['label' => 'Knowledge Hub', 'url' => '/articles', 'sections' => [
        'intro' => ['label' => 'Top of the page', 'fixed' => true, 'fields' => [
            'eyebrow' => $text('Small line above the heading', 'Insights, Advice & Professional Guidance', $optional),
            'heading' => $text('Heading', 'Explore Professional Insights & Guidance'),
            'text' => $area('Introduction', 'Discover articles written by therapists, counsellors, coaches and wellness professionals to help you better understand yourself, your relationships and your wellbeing.'),
        ]],
        'categories' => ['label' => 'Categories', 'fields' => ['heading' => $text('Heading', 'Browse by category')], 'help' => 'The categories are under Pages and guides, Knowledge Hub categories.'],
        'featured' => ['label' => 'Featured articles', 'fields' => ['heading' => $text('Heading', 'Featured articles')], 'help' => 'Choose the articles under Articles, Featured positions.'],
        'latest' => ['label' => 'Latest articles', 'fields' => ['heading' => $text('Heading', 'Latest articles')]],
        'editors' => ['label' => 'Editor’s picks', 'fields' => ['heading' => $text('Heading', 'Editor’s picks')], 'help' => 'Hidden while no articles are chosen.'],
        'popular' => ['label' => 'Popular articles', 'fields' => ['heading' => $text('Heading', 'Popular articles')], 'help' => 'Filled from real reading figures. Hidden until articles have readers.'],
        'trending' => ['label' => 'Trending articles', 'fields' => ['heading' => $text('Heading', 'Read a lot this fortnight')], 'help' => 'Filled from real reading figures. Hidden until articles have readers.'],
        'seasonal' => ['label' => 'Seasonal articles', 'fields' => ['heading' => $text('Heading', 'For this time of year')], 'help' => 'Hidden while no articles are chosen.'],
        'professions' => ['label' => 'Professional specialities', 'fields' => ['heading' => $text('Heading', 'Browse by professional speciality')]],
        'contributors' => ['label' => 'Contributors', 'fields' => ['heading' => $text('Heading', 'Meet our contributors')]],
        'contribute' => ['label' => 'Invitation to write', 'fields' => [
            'heading' => $text('Heading', 'Are you a therapist or wellness professional?'), 'text' => $area('Text', 'Share your knowledge with thousands of South Africans.'), 'button' => $text('Button', 'Become a Contributor'),
        ]],
        'disclaimer' => ['label' => 'Notice under every article', 'fixed' => true, 'fields' => ['text' => $area('Notice', 'Articles published on Therapista are intended for general educational and informational purposes. They do not constitute individual medical, psychological or therapeutic advice, diagnosis or treatment. Readers should consult an appropriately qualified professional regarding their individual circumstances. In an emergency, seek appropriate emergency assistance.')]],
        'seo' => $seo('Therapy and Wellbeing Articles | Therapista Knowledge Hub', 'Articles by South African psychologists, counsellors, coaches and wellness professionals about mental health, relationships, parenting and wellbeing.'),
    ]],
    'contribute' => ['label' => 'Write for the Knowledge Hub', 'url' => '/contribute', 'sections' => [
        'intro' => ['label' => 'Top of the page', 'fixed' => true, 'fields' => [
            'heading' => $text('Heading', 'Share Your Knowledge. Make a Difference.'),
            'text' => $area('Introduction', 'Therapista welcomes qualified professionals and relevant wellness practitioners who want to contribute educational articles that help South Africans better understand their mental health, relationships, personal development and overall wellbeing.'),
            'button' => $text('Button', 'Become a Contributor'),
        ]],
        ...array_map(fn (array $row): array => ['label' => $row[0], 'fields' => ['heading' => $text('Heading', $row[0]), 'body' => ['label' => 'Text', 'type' => 'markdown', 'default' => $row[1]]]], [
            'who' => ['Who can contribute', <<<'MD'
                - Psychologists, counsellors, social workers, psychiatrists, occupational therapists and other professionals registered with a statutory council.
                - Coaches, wellness practitioners and holistic practitioners whose work is relevant to wellbeing.

                Every contributor needs a verified Therapista profile and a package that includes articles. Your name, photo and professional title come from that profile, so nobody can write under another person's name.
                MD],
            'topics' => ['Accepted topics', <<<'MD'
                Mental health, relationships, children and parenting, personal development, work and career, stress, grief, trauma, addiction and holistic wellbeing.

                We look for one clear question answered well, for readers in South Africa. We do not publish advertisements, price lists or articles that only promote a practice.
                MD],
            'process' => ['How to submit an article', <<<'MD'
                1. Write your article under My Articles. Drafts save by themselves.
                2. Choose a category, add tags and a main picture, and list your sources.
                3. Preview it on a computer, tablet and phone.
                4. Confirm the declarations and send it to our editors.
                MD],
            'standards' => ['Editorial standards', <<<'MD'
                - Write plainly and with respect for people who are struggling.
                - Support facts and figures with sources that readers can find. Never invent a reference.
                - Do not diagnose readers, promise results or tell anyone to change their medication.
                - Say where to find help when an article deals with suicide, abuse or other danger.
                MD],
            'conduct' => ['Professional conduct', <<<'MD'
                Your council's ethical rules apply here too, including those on advertising. Stay within your training and registration.

                Never include anything that could identify a client, even with permission and even with a changed name. Say so if you have a financial interest in something you write about.
                MD],
            'wellness' => ['Coaches and wellness practitioners', <<<'MD'
                If you are not registered with a statutory council, you are welcome to write about your own field.

                - Your article shows your real title. It never describes you as a registered health professional.
                - Do not claim to diagnose or treat a medical or psychological condition.
                - Say when evidence for a practice is limited, and that it does not replace medical or psychological care.
                MD],
            'copyright' => ['Copyright, pictures and AI', <<<'MD'
                - Only send work that is your own. We check for copied text and do not publish plagiarised articles.
                - Quote briefly, and name the source.
                - Use pictures you own or have a licence for, and give the credit the licence asks for. People in a picture must have agreed.
                - Tell us if you used an AI tool. You stay responsible for every fact and every source. Readers see a note when AI was used.
                MD],
            'review' => ['How we review articles', <<<'MD'
                An editor reads every article before it is published. The editor may approve it, ask for changes or decline it, and always tells you why. You can follow each step under My Articles.

                Changes to a published article are reviewed too. Readers keep seeing the approved version until then.
                MD],
            'conditions' => ['Conditions for publication', <<<'MD'
                Publication is not guaranteed. We choose the publication date, and look at the date you prefer. We may take an article offline when it is out of date, inaccurate, harmful or against these guidelines.

                Being published or recognised as a contributor says nothing about your clinical skill or accreditation.
                MD],
            'ownership' => ['Ownership and licence', <<<'MD'
                - **You own your article.** You may publish it elsewhere too.
                - You allow Therapista, without payment, to publish, edit for clarity, format, translate, share and republish it on Therapista and in Therapista's newsletters and social media.
                - We always name you as the author. We ask you before we change the meaning of what you wrote.
                - Pictures stay the property of whoever owns them.
                - **Corrections:** change your article under My Articles, or write to us. We correct mistakes and show the date.
                - **Taking an article down:** ask us at any time. We remove it from Therapista, though we cannot recall copies others have made.
                - **Complaints:** if an article uses your work or identifies you, use Report on the article or our contact page.
                MD],
        ]),
        'start' => ['label' => 'How to become a contributor', 'fields' => [
            'heading' => $text('Heading', 'How to become a contributor'), 'items' => $list('Steps', 'step', $pairs, [
                ['title' => 'Join Therapista', 'text' => 'Create a practitioner account and complete your profile.'],
                ['title' => 'Get verified', 'text' => 'Send your registration or qualifications for our team to check.'],
                ['title' => 'Choose a package with articles', 'text' => 'You can change your package at any time.'],
                ['title' => 'Write your first article', 'text' => 'Open My Articles and choose Create article.'],
            ]), 'button' => $text('Button', 'Become a Contributor'),
        ]],
        'seo' => $seo('Write for the Therapista Knowledge Hub', 'Therapists, counsellors and wellness practitioners can share articles with readers across South Africa. Read our guidelines, review process and ownership terms.'),
    ]],
    'contact' => ['label' => 'Contact', 'url' => '/contact', 'sections' => [
        'intro' => $intro('Contact Therapista', 'For help with your account, a listing or a booking. To reach a practitioner, please use the enquiry form on their profile.'),
        'other' => ['label' => 'Other ways to reach us', 'fixed' => true, 'help' => 'The email address and telephone number are under Admin, Settings.', 'fields' => ['heading' => $text('Heading', 'Other ways to reach us'), 'text' => $area('Extra text', '', ['optional' => true, 'help' => 'For example your office hours or postal address.'])]],
        'seo' => $seo('Contact Therapista', 'Get help with your account, a listing or a booking.'),
    ]],
    'privacy_requests' => ['label' => 'Personal information requests', 'url' => '/privacy-requests', 'sections' => [
        'intro' => $intro('Your personal information', 'Under the Protection of Personal Information Act you may ask what we hold about you, and have it corrected or deleted. We answer within 30 days and may first ask you to confirm who you are.'),
        'seo' => $seo('Your Personal Information | Therapista', 'Ask for a copy of your information, or have it corrected or deleted.'),
    ]],

    'menus' => ['label' => 'Menus', 'url' => '/', 'shared' => true, 'sections' => [
        'header' => ['label' => 'Main menu', 'fixed' => true, 'help' => 'Six short links fit on a laptop screen.', 'fields' => ['links' => $links([['Find a therapist', '/therapists'], ['Specialisations', '/specialisations'], ['Online therapy', '/online-therapy'], ['Medical aid', '/medical-aid'], ['How it works', '/how-it-works'], ['Knowledge Hub', '/articles']]), 'join' => $text('Button for practitioners', 'Join as a therapist')]],
        'column_1' => $column('Footer, column 1', 'Find help', [['Find a therapist', '/therapists'], ['Help me choose', '/find-your-match'], ['Online therapy', '/online-therapy'], ['Face-to-face therapy', '/face-to-face-therapy'], ['Search by medical aid', '/medical-aid']]),
        'column_2' => $column('Footer, column 2', 'About', [['About Therapista', '/about'], ['How it works', '/how-it-works'], ['Questions', '/faq'], ['Knowledge Hub', '/articles'], ['Resources', '/resources'], ['Contact', '/contact']]),
        'column_3' => $column('Footer, column 3', 'Professionals', [['List your practice', '/join'], ['Packages and prices', '/join#packages'], ['Write for us', '/contribute'], ['Log in', '/login']]),
        'column_4' => $column('Footer, column 4', 'Legal', [['Terms', '/terms'], ['Privacy', '/privacy'], ['Cookies', '/cookies'], ['Your information', '/privacy-requests']]),
        'column_5' => $column('Footer, column 5', '', [], hidden: true),
        'social' => ['label' => 'Social media links', 'hidden' => true, 'help' => 'Shown at the bottom of the footer.', 'fields' => ['links' => $links([])]],
    ]],
    'notices' => ['label' => 'Emergency and legal notices', 'url' => '/', 'shared' => true, 'sections' => [
        'emergency' => ['label' => 'Emergency notice', 'fixed' => true, 'help' => 'Use {emergency}, {suicide_line} and {mental_health_line} where a number belongs. The numbers are under Admin, Settings.', 'fields' => [
            'title' => $text('First sentence, in bold', 'Therapista is not an emergency service.'),
            'text' => $area('Notice', 'If someone is in danger, call {emergency} or go to the nearest emergency department. The Suicide Crisis Helpline is {suicide_line}.', ['must_contain' => ['{emergency}', '{suicide_line}']]),
            'footer' => $area('Shorter notice in the footer', 'Therapista is not an emergency service. Call {emergency} in an emergency, or the Suicide Crisis Helpline on {suicide_line}.', ['must_contain' => ['{emergency}', '{suicide_line}']]),
        ]],
        'medical_aid' => ['label' => 'Medical aid notice', 'fixed' => true, 'help' => 'Shown with every medical aid detail. Ask your attorney before changing it.', 'fields' => ['text' => $area('Notice', 'Medical aid information is supplied by the practitioner and is provided for general guidance. Benefits, authorisations, provider networks and reimbursement depend on your individual scheme and plan. Please confirm your benefits directly with your medical aid before your appointment.')]],
        'payment' => ['label' => 'Payment notices', 'fixed' => true, 'fields' => ['booking' => $area('When someone books', 'Payment for your consultation is arranged directly with the therapist. Therapista does not collect consultation fees.'), 'profile' => $area('On a profile', 'You pay the practitioner directly. Therapista does not collect consultation fees.')]],
        'footer' => ['label' => 'Footer statement', 'fixed' => true, 'fields' => ['text' => $area('Statement', 'Therapista is a discovery and booking marketplace. It does not provide therapy, collect consultation fees or process medical aid claims. Practitioners are independent and responsible for their own services.')]],
    ]],
];
