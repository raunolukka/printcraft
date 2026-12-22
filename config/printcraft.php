<?php

return [

    /*
    | Serveris slice'imine Bambu Studio käsurea kaudu.
    | Windowsis on vaikimisi tavaline paigalduskoht, serveris anna tee .env failis.
    */
    'slicer' => [
        // Väljas serveris, kus slicer'it pole (Elkdata): siis loetakse ainult arvutis viilutatud 3MF-faile
        'enabled' => (bool) env('SLICER_ENABLED', true),

        'bambu_studio' => env('BAMBU_STUDIO_PATH', PHP_OS_FAMILY === 'Windows'
            ? 'C:\\Program Files\\Bambu Studio\\bambu-studio.exe'
            : '/opt/bambu-studio/bambu-studio'),

        // Bambu süsteemiprofiilide kaust (seal on BBL.json). Tühi = programmi kõrval resources/profiles/BBL
        'profiles' => env('BAMBU_PROFILES_PATH'),

        // OrcaSlicer Creality ja Sovoli printerite jaoks (sama käsurida mis Bambu Studiol)
        'orca_slicer' => env('ORCA_SLICER_PATH', PHP_OS_FAMILY === 'Windows'
            ? 'C:\\Program Files\\OrcaSlicer\\orca-slicer.exe'
            : '/opt/orca-slicer/orca-slicer'),

        // Kaust, kus on tootjate profiilid (Creality.json, Sovol.json, …). Tühi = programmi kõrval resources/profiles
        'orca_profiles' => env('ORCA_PROFILES_PATH'),

        // Tootjad, mille printereid Printcraft OrcaSlicer'iga slice'ib
        'orca_vendors' => ['Creality', 'Sovol'],

        // Plaat, millega Printcraft prindib (Bambu: Cool Plate, Engineering Plate, High Temp Plate, Textured PEI Plate, Supertack Plate)
        'bed_type' => env('BAMBU_BED_TYPE', 'Textured PEI Plate'),

        // Ühe slice'i ajapiirang sekundites
        'timeout' => (int) env('BAMBU_TIMEOUT', 600),
    ],


    /*
    | Seinatähed: kliendi tekst 3D-prinditud tähtedeks, kinnitus kahepoolse teibiga.
    | Kirjad on vabalt kasutatavad (SIL Open Font License), failid public/fonts/wall-letters.
    */
    'wall_letters' => [
        // Kirjad gruppide kaupa. Võti läheb tellimuse rea arvutusse, ära muuda olemasolevaid võtmeid.
        'fonts' => [
            'montserrat' => ['label' => 'Montserrat', 'group' => 'Kaasaegne', 'file' => 'Montserrat-Bold.ttf'],
            'poppins' => ['label' => 'Poppins', 'group' => 'Kaasaegne', 'file' => 'Poppins-Bold.ttf'],
            'outfit' => ['label' => 'Outfit', 'group' => 'Kaasaegne', 'file' => 'Outfit-SemiBold.ttf'],
            'unbounded' => ['label' => 'Unbounded', 'group' => 'Kaasaegne', 'file' => 'Unbounded-SemiBold.ttf'],
            'bold' => ['label' => 'Archivo Black', 'group' => 'Kaasaegne', 'file' => 'ArchivoBlack-Regular.ttf'],
            'bebas' => ['label' => 'Bebas Neue', 'group' => 'Kaasaegne', 'file' => 'BebasNeue-Regular.ttf'],
            'oswald' => ['label' => 'Oswald', 'group' => 'Kaasaegne', 'file' => 'Oswald-SemiBold.ttf'],
            'fredoka' => ['label' => 'Fredoka', 'group' => 'Ümar ja mänguline', 'file' => 'Fredoka-SemiBold.ttf'],
            'round' => ['label' => 'Paytone One', 'group' => 'Ümar ja mänguline', 'file' => 'PaytoneOne-Regular.ttf'],
            'righteous' => ['label' => 'Righteous', 'group' => 'Ümar ja mänguline', 'file' => 'Righteous-Regular.ttf'],
            'lilita' => ['label' => 'Lilita One', 'group' => 'Ümar ja mänguline', 'file' => 'LilitaOne-Regular.ttf'],
            'serif' => ['label' => 'DM Serif Display', 'group' => 'Seriif', 'file' => 'DMSerifDisplay-Regular.ttf'],
            'fraunces' => ['label' => 'Fraunces', 'group' => 'Seriif', 'file' => 'Fraunces-Bold.ttf'],
            'alfaslab' => ['label' => 'Alfa Slab One', 'group' => 'Seriif', 'file' => 'AlfaSlabOne-Regular.ttf'],
            'script' => ['label' => 'Pacifico', 'group' => 'Käekiri', 'file' => 'Pacifico-Regular.ttf'],
            'lobster' => ['label' => 'Lobster', 'group' => 'Käekiri', 'file' => 'Lobster-Regular.ttf'],
            'courgette' => ['label' => 'Courgette', 'group' => 'Käekiri', 'file' => 'Courgette-Regular.ttf'],
            'kalam' => ['label' => 'Kalam', 'group' => 'Käekiri', 'file' => 'Kalam-Bold.ttf'],
        ],

        // Suurtähe kõrgus mm => vaikimisi hind tähe kohta (tühik tasuta). Muuda vastavalt oma hinnastusele.
        'prices' => [50 => 2.50, 80 => 3.00, 100 => 3.50, 120 => 4.00, 150 => 4.80, 200 => 7.00],

        'thickness' => 10,      // tähe paksus, mm
        'recess_depth' => 0.5,  // teibi süvend tagaküljel, mm
        'recess_margin' => 2.5, // süvendi kaugus tähe servast, mm
        'fill_factor' => 0.6,   // grammide hinnang: tahke maht × tihedus × see (3 seina, 15% täide)
        // Avalik tellimisvorm (app.printcraft.ee/seinatahed/tellimus): värvid, mida pakume, ja kuhu teade läheb
        'public' => [
            'show_price' => true,
            'reply_time' => 'ühe tööpäeva jooksul',
            'notify_email' => env('WALL_LETTERS_NOTIFY_EMAIL', 'info@printcraft.ee'),
            'colors' => [
                'must' => ['label' => 'Must', 'hex' => '#1f1f22', 'match' => 'black'],
                'valge' => ['label' => 'Valge', 'hex' => '#f3f2ee', 'match' => 'white'],
                'hall' => ['label' => 'Hall', 'hex' => '#8c9095', 'match' => 'gr[ae]y'],
                'beez' => ['label' => 'Beež', 'hex' => '#d9c6a5', 'match' => 'beige'],
                'pruun' => ['label' => 'Pruun', 'hex' => '#7a5236', 'match' => 'brown'],
                'roosa' => ['label' => 'Roosa', 'hex' => '#e58fae', 'match' => 'pink'],
                'roheline' => ['label' => 'Roheline', 'hex' => '#3f6b4a', 'match' => 'green'],
                'sinine' => ['label' => 'Sinine', 'hex' => '#2f5f9e', 'match' => 'blue'],
            ],
        ],

        'vat_rate' => 0,        // Printcraft ei ole käibemaksukohustuslane. Kui saab, pane 24: kliendi hindadele lisandub km
        'min_stroke' => 6,      // kitsaim lubatud joon, mm: õhemad kohad (seriifid, käekirja sabad) paksendatakse, et ei murduks
    ],

];
