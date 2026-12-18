<?php

return [

    /*
    | Serveris slice'imine Bambu Studio käsurea kaudu.
    | Windowsis on vaikimisi tavaline paigalduskoht, serveris anna tee .env failis.
    */
    'slicer' => [
        'bambu_studio' => env('BAMBU_STUDIO_PATH', PHP_OS_FAMILY === 'Windows'
            ? 'C:\\Program Files\\Bambu Studio\\bambu-studio.exe'
            : '/opt/bambu-studio/bambu-studio'),

        // Bambu süsteemiprofiilide kaust (seal on BBL.json). Tühi = programmi kõrval resources/profiles/BBL
        'profiles' => env('BAMBU_PROFILES_PATH'),

        // Plaat, millega Printcraft prindib (Bambu: Cool Plate, Engineering Plate, High Temp Plate, Textured PEI Plate, Supertack Plate)
        'bed_type' => env('BAMBU_BED_TYPE', 'Textured PEI Plate'),

        // Ühe slice'i ajapiirang sekundites
        'timeout' => (int) env('BAMBU_TIMEOUT', 600),
    ],

];
