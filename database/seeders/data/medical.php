<?php

/*
 * Medical schemes registered in South Africa.
 *
 * Sources, all read on 25 December 2026:
 * - Scheme names and open/restricted status: Council for Medical Schemes,
 *   Annual Report 2025/26 (70 schemes). Mint was approved in December 2026.
 * - Plans: the scheme's 2026 guide where one could be read, otherwise a comparison
 *   site (Bonitas, Fedhealth, GEMS). The URL is stored with each scheme.
 * - Administrators: only entered where a current source confirmed them.
 *
 * An administrator is a separate company from the scheme it serves, so the two
 * are never treated as the same thing. Plans change every January: review them
 * under Admin, Medical aid.
 */
return [
    'reviewed_on' => '2026-12-25',
    'administrators' => ['Discovery Health (Pty) Ltd', 'Momentum Health Solutions', 'Medscheme', 'Kaelo Prime Cure'],

    // name => [short name, membership, popular, administrator, aliases, plans, source]
    'detailed' => [
        'Discovery Health Medical Scheme' => ['Discovery Health', 'open', true, 'Discovery Health (Pty) Ltd', ['Discovery', 'DHMS'], [
            'Executive' => ['Executive Plan'],
            'Comprehensive' => ['Classic Comprehensive', 'Classic Smart Comprehensive'],
            'Priority' => ['Classic Priority', 'Essential Priority'],
            'Saver' => ['Classic Saver', 'Essential Saver', 'Classic Delta Saver', 'Essential Delta Saver', 'Coastal Saver'],
            'Smart Saver' => ['Classic Smart Saver', 'Essential Smart Saver'],
            'Smart' => ['Classic Smart', 'Essential Smart', 'Essential Dynamic Smart', 'Active Smart'],
            'Core' => ['Classic Core', 'Essential Core', 'Classic Delta Core', 'Essential Delta Core', 'Coastal Core'],
            'KeyCare' => ['KeyCare Plus', 'KeyCare Core', 'KeyCare Start', 'KeyCare Start Regional'],
        ], 'https://hr.uct.ac.za/sites/default/files/media/documents/hr_uct_ac_za/386/discovery-health-2026-guide-to-selecting-your-health-plan.pdf'],
        'Bonitas Medical Fund' => ['Bonitas', 'open', true, 'Momentum Health Solutions', [], [
            'Traditional' => ['Standard', 'Standard Select', 'Primary', 'BonPrime'],
            'Savings' => ['BonFit', 'BonSave', 'BonComplete', 'BonClassic', 'BonComprehensive'],
            'Hospital' => ['Hospital Standard', 'BonEssential', 'BonEssential Select', 'BonCore'],
            'Edge' => ['BonStart', 'BonStart Plus'],
            'Income-based' => ['BonCap'],
        ], 'https://moneytoday.co.za/compare/medical-aid/bonitas'],
        'Momentum Medical Scheme' => ['Momentum', 'open', true, 'Momentum Health Solutions', ['Momentum Health'], [
            null => ['Ingwe', 'Evolve', 'Custom', 'Incentive', 'Extender', 'Summit'],
        ], 'https://aon.co.za/media/vjzpxasf/2026_momentum_medical_scheme_marketing_brochure.pdf'],
        'Bestmed Medical Scheme' => ['Bestmed', 'open', true, null, [], [
            'Beat' => ['Beat1', 'Beat1 Network', 'Beat2', 'Beat2 Network', 'Beat3', 'Beat3 Network', 'Beat3 Plus', 'Beat4'],
            'Pace' => ['Pace1', 'Pace2', 'Pace3', 'Pace4'],
            'Rhythm' => ['Rhythm1', 'Rhythm2'],
        ], 'https://www.bestmed.co.za/-/media/project/bestmed/downloads/member_guides/2026/your-guide-to-bestmed-20262.pdf'],
        'Medihelp' => ['Medihelp', 'open', true, null, [], [
            null => ['MedMove! Student', 'MedMove!', 'MedVital Elect', 'MedVital', 'MedAdd Elect', 'MedAdd', 'MedSaver', 'MedReach', 'MedPrime Elect', 'MedPrime', 'MedElite', 'MedPlus'],
        ], 'https://aon.co.za/media/gybdq0mk/medihelp-member-guide-2026.pdf'],
        'Medshield Medical Scheme' => ['Medshield', 'open', true, null, [], [
            null => ['PremiumPlus', 'MediBonus', 'MediSaver', 'MediPlus', 'MediCore', 'MediValue', 'MediPhila', 'MediCurve'],
        ], 'https://medshield.co.za/2026-products/2026-benefit-options/'],
        'Government Employees Medical Scheme' => ['GEMS', 'restricted', true, null, ['GEMS medical aid'], [
            null => ['Tanzanite One', 'Beryl', 'Ruby', 'Emerald Value', 'Emerald', 'Onyx'],
        ], 'https://moneywise-2mr.pages.dev/compare/medical-aid/gems'],
        'Fedhealth Medical Scheme' => ['Fedhealth', 'open', true, 'Medscheme', [], [
            'flexiFED' => ['flexiFEDSavvy', 'flexiFED 1', 'flexiFED 1 Elect', 'flexiFED 2', 'flexiFED 2 Elect', 'flexiFED 3', 'flexiFED 4'],
            'sureFED' => ['sureFED Essential', 'sureFED Plus'],
            'myFED' => ['myFED'],
            'maxima' => ['maxima EXEC', 'maxima PLUS'],
        ], 'https://moneywise-2mr.pages.dev/compare/medical-aid/fedhealth'],
    ],

    'open' => [
        'Cape Medical Plan' => 'Cape Medical Plan', 'CompCare Medical Scheme' => 'CompCare', 'Genesis Medical Scheme' => 'Genesis',
        'KeyHealth Medical Scheme' => 'KeyHealth', 'Makoti Medical Scheme' => 'Makoti', 'Medimed Medical Scheme' => 'Medimed',
        'Sizwe Hosmed Medical Scheme' => 'Sizwe Hosmed', 'Suremed Health' => 'Suremed', 'Thebemed' => 'Thebemed',
    ],

    'restricted' => [
        'South African Police Service Medical Scheme' => 'Polmed', 'Bankmed' => 'Bankmed', 'Profmed' => 'Profmed',
        'AECI Medical Aid Society' => 'AECI', 'Alliance-Midmed Medical Scheme' => 'Alliance-Midmed', 'Anglo Medical Scheme' => 'Anglo',
        'Anglovaal Group Medical Scheme' => 'Anglovaal', 'Barloworld Medical Scheme' => 'Barloworld', 'BMW Employees Medical Aid Society' => 'BMW',
        'BP Medical Aid Society' => 'BP', 'Building & Construction Industry Medical Aid Fund' => 'BCIMA', 'Chartered Accountants (SA) Medical Aid Fund' => 'CAMAF',
        'Consumer Goods Medical Scheme' => 'Consumer Goods', 'De Beers Benefit Society' => 'De Beers', 'Engen Medical Benefit Fund' => 'Engen',
        'Fishing Industry Medical Scheme' => 'Fishmed', 'Foodmed Medical Scheme' => 'Foodmed', 'Glencore Medical Scheme' => 'Glencore',
        "Golden Arrow Employees' Medical Benefit Fund" => 'Golden Arrow', 'Horizon Medical Scheme' => 'Horizon', 'Impala Medical Plan' => 'Impala',
        'Imperial Group Medical Scheme' => 'Imperial', 'LA Health Medical Scheme' => 'LA Health', 'Libcare Medical Scheme' => 'Libcare',
        'Malcor Medical Scheme' => 'Malcor', 'Massmart Health Plan' => 'Massmart', 'MBMed Medical Aid Fund' => 'MBMed', 'Medipos Medical Scheme' => 'Medipos',
        'Moto Health Care' => 'Moto Health Care', 'MultiChoice Medical Aid Scheme' => 'MultiChoice', 'Netcare Medical Scheme' => 'Netcare',
        'Old Mutual Staff Medical Aid Fund' => 'Old Mutual Staff', 'Parmed Medical Aid Scheme' => 'Parmed', 'PG Group Medical Scheme' => 'PG Group',
        'Pick n Pay Medical Scheme' => 'Pick n Pay', 'Platinum Health' => 'Platinum Health', 'Rand Water Medical Scheme' => 'Rand Water',
        'Remedi Medical Aid Scheme' => 'Remedi', 'Retail Medical Scheme' => 'Retail', 'Rhodes University Medical Scheme' => 'Rhodes University',
        'South African Breweries Medical Aid Scheme' => 'SABMAS', 'SABC Medical Scheme' => 'SABC', 'SAMWUMed' => 'SAMWUMed', 'Sasolmed' => 'Sasolmed',
        'Sedmed' => 'Sedmed', 'Sisonke Health Medical Scheme' => 'Sisonke Health', 'TFG Medical Aid Scheme' => 'TFG', 'Transmed Medical Fund' => 'Transmed',
        'Tsogo Sun Group Medical Scheme' => 'Tsogo Sun', 'Umvuzo Health Medical Scheme' => 'Umvuzo Health', 'University of KwaZulu-Natal Medical Scheme' => 'UKZN',
        'Witwatersrand and Coalfields Medical Aid Scheme' => 'WCMAS', 'Wooltru Healthcare Fund' => 'Wooltru',
    ],
];
