<?php

return [
    /*
     * Marche proposte alla creazione di un tenant (catalogo iniziale modificabile: nuove marche e
     * modelli si aggiungono digitandoli nella scheda veicolo). Elenco di marche reali di uso comune.
     */
    'default_makes' => [
        'car' => [
            'Abarth', 'Alfa Romeo', 'Audi', 'BMW', 'Citroën', 'Cupra', 'Dacia', 'DS', 'Fiat', 'Ford',
            'Honda', 'Hyundai', 'Jaguar', 'Jeep', 'Kia', 'Lancia', 'Land Rover', 'Lexus', 'Maserati',
            'Mazda', 'Mercedes-Benz', 'MG', 'Mini', 'Mitsubishi', 'Nissan', 'Opel', 'Peugeot', 'Porsche',
            'Renault', 'Seat', 'Skoda', 'Smart', 'Subaru', 'Suzuki', 'Tesla', 'Toyota', 'Volkswagen', 'Volvo',
        ],
        'motorcycle' => [
            'Aprilia', 'Benelli', 'BMW', 'Ducati', 'Harley-Davidson', 'Honda', 'Husqvarna', 'Kawasaki',
            'KTM', 'Kymco', 'Moto Guzzi', 'MV Agusta', 'Piaggio', 'Royal Enfield', 'Suzuki', 'SYM',
            'Triumph', 'Vespa', 'Yamaha',
        ],
    ],

    'emission_classes' => ['Euro 0', 'Euro 1', 'Euro 2', 'Euro 3', 'Euro 4', 'Euro 5', 'Euro 6', 'Euro 6b', 'Euro 6c', 'Euro 6d-TEMP', 'Euro 6d', 'Euro 6e'],

    /*
     * Limiti di caricamento (dichiarati nell'interfaccia). Il tipo è verificato sul contenuto reale.
     */
    'photos' => [
        'max_kb' => (int) env('VEHICLE_PHOTO_MAX_KB', 15360),
        'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
        'max_per_vehicle' => (int) env('VEHICLE_PHOTO_MAX_COUNT', 40),
        'min_side_px' => 400,
        // Varianti WebP generate al caricamento (larghezza massima, lato lungo).
        'variants' => ['thumb' => 320, 'medium' => 800, 'large' => 1600],
        'quality' => 82,
    ],

    'documents' => [
        'max_kb' => (int) env('VEHICLE_DOCUMENT_MAX_KB', 20480),
        'mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
    ],
];
