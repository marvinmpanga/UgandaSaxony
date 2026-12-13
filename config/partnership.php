<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Contact form recipient
    |--------------------------------------------------------------------------
    |
    | Public contact-form submissions are emailed to this address.
    |
    */

    'contact_recipient' => env('CONTACT_RECIPIENT', 'info@uganda-saxonypartnership.org'),

    /*
    |--------------------------------------------------------------------------
    | Search Engine Optimization (SEO)
    |--------------------------------------------------------------------------
    |
    | Default metadata, Open Graph assets, verification tokens, and indexing
    | settings used across public pages, XML sitemaps, and robots.txt.
    |
    */

    'seo' => [
        'site_name' => env('SEO_SITE_NAME', 'Uganda–Saxony Partnership'),
        'default_title' => 'Uganda–Saxony Partnership | Building partnerships for sustainable development',
        'default_description' => 'Strengthening cooperation between schools, civil society organisations and institutions in Uganda and the Free State of Saxony.',
        'default_image' => '/images/legacy/hero-1.jpg',
        'logo' => '/images/legacy/logo.png',
        'locale' => 'en_US',
        'twitter_handle' => '@uganda_saxony',
        'allow_indexing' => filter_var(env('SEO_ALLOW_INDEXING', true), FILTER_VALIDATE_BOOL),
        'google_site_verification' => env('GOOGLE_SITE_VERIFICATION'),
        'bing_site_verification' => env('BING_SITE_VERIFICATION'),
        'social_profiles' => [
            'https://twitter.com/uganda_saxony',
            'https://www.facebook.com/profile.php?id=100094606894335',
            'https://www.instagram.com/uganda_saxony_partnership/',
            'https://www.facebook.com/profile.php?id=100094409740783',
            'https://www.instagram.com/ugandasachsenpartnerschaft/',
        ],
    ],

];
