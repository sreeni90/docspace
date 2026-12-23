<?php

return [
    /*
    | Languages a help center can offer, by code, with the name readers see.
    | The help center's own interface (buttons, headings, notices) is
    | translated for the codes in ui_locales; with any other language the
    | articles are translated and the interface stays in English.
    */
    'locales' => [
        'en' => 'English',
        'es' => 'Español',
        'fr' => 'Français',
        'de' => 'Deutsch',
        'it' => 'Italiano',
        'pt' => 'Português',
        'nl' => 'Nederlands',
        'pl' => 'Polski',
        'tr' => 'Türkçe',
        'id' => 'Bahasa Indonesia',
        'hi' => 'हिन्दी',
        'te' => 'తెలుగు',
        'ta' => 'தமிழ்',
        'ja' => '日本語',
        'ko' => '한국어',
        'zh' => '中文',
    ],

    'ui_locales' => ['en', 'es', 'hi'],

    // Languages a help center can offer besides the one its articles are written in.
    'max_extra_locales' => 8,
];
