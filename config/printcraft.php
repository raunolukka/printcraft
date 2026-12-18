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

];
