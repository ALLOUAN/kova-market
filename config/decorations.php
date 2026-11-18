<?php

/*
|--------------------------------------------------------------------------
| Event decorations of the storefront (back-office "Décorations")
|--------------------------------------------------------------------------
|
| One theme per big event of the year in Côte d'Ivoire. Each one dresses the white margins of wide screens (a column
| on each side: a ribbon, pieces hanging on threads, sparkles, a scene at the bottom), hangs a garland under the
| header on smaller screens and puts an accessory on the logo's "A". "image": the margins show the event's
| illustration (public/assets/images/decor/<event>-left.webp and -right.webp, transparent) instead of the drawn
| pieces, which still make the garland; "motion" animates its sparkles over it ("fall", "rise" or "twinkle"). Pieces
| are SVG symbols of
| resources/views/partials/decor/symbols.blade.php ("kxd-<name>").
|
| "period": the default yearly period, "MM-DD" to "MM-DD" (across the new year when the end comes first), or a
| computed one ("easter", "mothers_day", "black_friday"); null for an event whose dates change every year (lunar
| calendar), to be typed in the back-office. The list order is the priority when two periods overlap.
|
*/

return [

    'events' => [

        'new_year' => [
            'image' => true,
            'motion' => 'fall',
            // The elements of the picture that move (php artisan decor:scenes cuts them out): name, box [x, y, width,
            // height] and pivot [x, y] in pixels of <event>-left.webp, and how it moves (swing, pulse, glow, beat,
            // float, wave, tilt, clink-left, clink-right). No text in it: the right side is the left one mirrored.
            'scene_mirror' => true,
            'scene' => [
                ['firework', [0, 0, 430, 262], [180, 130], 'pulse'],
                ['star-top', [170, 268, 106, 106], [222, 270], 'swing'],
                ['ball-blue', [95, 312, 76, 90], [131, 314], 'swing'],
                ['ball-gold', [100, 402, 146, 164], [172, 404], 'swing'],
                ['star-low', [35, 540, 110, 106], [88, 542], 'swing'],
                ['glass-left', [100, 636, 105, 214], [150, 850], 'clink-left'],
                ['glass-right', [205, 636, 125, 214], [262, 850], 'clink-right'],
            ],
            'name' => 'Nouvel An',
            'summary' => 'Feux d’artifice, flûtes et confettis dorés, « Bonne année » ; un chapeau de fête sur le logo.',
            'period' => ['12-31', '01-10'],
            'ribbon' => ['#0a2448', '#c69e3e'],
            'thread' => '#c69e3e',
            'hanging' => ['burst', 'star', 'bauble-gold', 'glass', 'burst-red', 'star'],
            'sparkles' => [['confetti', null], ['star', null], ['burst', '#c69e3e']],
            'bottom' => [['glass', 30, 46, 40, 100], ['glass', 66, 52, 40, 96], ['bauble-gold', 120, 92, 50, 56], ['confetti', 180, 100, 44, 44]],
            'caption' => 'Bonne année :year',
            'garland' => ['star', 'burst', 'bauble-gold', 'confetti', 'glass'],
            'accessory' => 'party-hat',
        ],

        'christmas' => [
            'name' => 'Noël',
            'summary' => 'Boules, cloches, étoiles, flocons, ruban et cadeaux ; un bonnet de Noël sur le logo.',
            'period' => ['12-01', '12-30'],
            'ribbon' => ['#c8102e', '#d4ad4f'],
            'thread' => '#c69e3e',
            'hanging' => ['bauble-red', 'star', 'bauble-gold', 'bells', 'bauble-green', 'bauble-red'],
            'sparkles' => [['flake', '#d4ad4f'], ['flake', '#c8102e'], ['star', null], ['flake', '#1e6b45']],
            'bottom' => [['fir', 0, 70, 150, 80], ['gift-red', 24, 70, 90, 80], ['gift-green', 114, 92, 70, 58], ['gift-white', 184, 112, 48, 38]],
            'garland' => ['bauble-red', 'star', 'bauble-gold', 'bells', 'bauble-green', 'flake'],
            'accessory' => 'santa-hat',
            'bow' => true,
        ],

        'valentine' => [
            'image' => true,
            'motion' => 'rise',
            'scene' => [
                ['heart-small', [160, 240, 100, 110], [208, 244], 'swing'],
                ['heart-big', [55, 315, 145, 150], [124, 318], 'swing'],
                ['heart-outline', [165, 405, 95, 120], [212, 465], 'beat'],
                ['hearts', [110, 560, 65, 60], [142, 590], 'beat'],
            ],
            'name' => 'Saint-Valentin',
            'summary' => 'Cœurs rouges et roses, roses et lettres d’amour ; un cœur sur le logo.',
            'period' => ['02-07', '02-14'],
            'ribbon' => ['#d61f4f', '#f7a8c0'],
            'thread' => '#e88aa6',
            'hanging' => ['heart', 'rose', 'heart-pink', 'envelope', 'heart', 'heart-pink'],
            'sparkles' => [['heart-pink', null], ['heart', null], ['star', null]],
            'bottom' => [['envelope', 20, 96, 70, 52], ['rose', 96, 60, 50, 90], ['heart', 150, 82, 64, 60], ['heart-pink', 206, 118, 30, 28]],
            'garland' => ['heart', 'heart-pink', 'rose', 'envelope'],
            'accessory' => 'heart',
            'bow' => true,
        ],

        'ramadan' => [
            'image' => true,
            'motion' => 'twinkle',
            'scene' => [
                ['lantern-left', [50, 240, 150, 335], [125, 244], 'swing'],
                ['lantern-right', [215, 135, 135, 280], [282, 139], 'swing'],
                ['star-top', [320, 85, 85, 85], [362, 88], 'swing'],
                ['star-mid', [205, 410, 65, 72], [237, 413], 'swing'],
                ['star-low', [62, 575, 46, 52], [85, 577], 'swing'],
                ['crescent', [110, 580, 240, 185], [230, 672], 'glow'],
                ['lantern-ground', [25, 850, 150, 230], [100, 965], 'glow'],
            ],
            'name' => 'Ramadan et Korité',
            'summary' => 'Croissants de lune, lanternes et étoiles dorées, dans la nuit bleue.',
            'period' => null,
            'ribbon' => ['#0a2448', '#d4ad4f'],
            'thread' => '#d4ad4f',
            'hanging' => ['lantern', 'star', 'crescent', 'lantern', 'star', 'lantern'],
            'sparkles' => [['star', null], ['star', null], ['crescent', null]],
            'bottom' => [['lantern', 26, 60, 50, 88], ['lantern', 86, 80, 40, 70], ['crescent', 140, 70, 70, 70], ['star', 206, 110, 30, 30]],
            'garland' => ['lantern', 'star', 'crescent'],
            'accessory' => 'crescent',
        ],

        'easter' => [
            'image' => true,
            'motion' => 'fall',
            'scene' => [
                ['egg-pink', [205, 140, 90, 128], [250, 144], 'swing'],
                ['egg-orange', [100, 200, 95, 136], [145, 204], 'swing'],
                ['egg-green', [20, 280, 90, 116], [65, 284], 'swing'],
                ['chick', [75, 720, 110, 122], [130, 830], 'float'],
            ],
            'name' => 'Pâques',
            'summary' => 'Œufs décorés, tulipes et panier ; des oreilles de lapin sur le logo.',
            'period' => 'easter',
            'ribbon' => ['#8fd3b6', '#f7d36a'],
            'thread' => '#c69e3e',
            'hanging' => ['egg-a', 'tulip', 'egg-b', 'egg-a', 'tulip', 'egg-b'],
            'sparkles' => [['flower', null], ['flower', null], ['star', null]],
            'bottom' => [['basket', 20, 64, 120, 86], ['egg-b', 146, 100, 36, 46], ['egg-a', 186, 108, 32, 40], ['tulip', 214, 80, 26, 70]],
            'garland' => ['egg-a', 'tulip', 'egg-b', 'flower'],
            'accessory' => 'bunny-ears',
        ],

        'tabaski' => [
            'image' => true,
            'motion' => 'twinkle',
            'scene' => [
                ['lantern-left', [30, 265, 115, 255], [88, 268], 'swing'],
                ['lantern-right', [230, 100, 110, 262], [285, 104], 'swing'],
                ['star', [338, 65, 90, 95], [382, 68], 'swing'],
                ['crescent', [125, 195, 120, 140], [185, 265], 'glow'],
                ['lantern-ground', [60, 710, 145, 300], [132, 860], 'glow'],
            ],
            'name' => 'Tabaski',
            'summary' => 'Croissants de lune, lanternes et étoiles, en vert et or.',
            'period' => null,
            'ribbon' => ['#1e6b45', '#d4ad4f'],
            'thread' => '#d4ad4f',
            'hanging' => ['crescent', 'lantern', 'star', 'crescent', 'lantern', 'star'],
            'sparkles' => [['star', null], ['star', null], ['crescent', null]],
            'bottom' => [['lantern', 26, 60, 50, 88], ['crescent', 90, 72, 66, 66], ['lantern', 160, 80, 40, 70], ['star', 206, 110, 30, 30]],
            'garland' => ['crescent', 'star', 'lantern'],
            'accessory' => 'crescent',
        ],

        'mothers_day' => [
            'image' => true,
            'motion' => 'fall',
            'scene' => [
                ['medallion', [55, 292, 265, 262], [185, 296], 'swing'],
                ['heart-a', [235, 505, 60, 55], [265, 532], 'beat'],
                ['heart-b', [195, 555, 45, 40], [217, 575], 'beat'],
            ],
            'name' => 'Fête des mères',
            'summary' => 'Tulipes, roses et cœurs, un bouquet en bas ; une fleur sur le logo.',
            'period' => 'mothers_day',
            'ribbon' => ['#e86a92', '#ffd1dc'],
            'thread' => '#e88aa6',
            'hanging' => ['tulip', 'heart-pink', 'rose', 'flower', 'tulip', 'heart'],
            'sparkles' => [['flower', null], ['heart-pink', null], ['flower', null]],
            'bottom' => [['bouquet', 40, 40, 110, 110], ['heart-pink', 160, 100, 40, 38], ['flower', 206, 112, 30, 30]],
            'garland' => ['tulip', 'heart-pink', 'flower', 'rose'],
            'accessory' => 'flower',
            'bow' => true,
        ],

        'independence' => [
            'image' => true,
            'motion' => 'fall',
            'scene' => [
                ['flag', [75, 30, 265, 200], [85, 125], 'wave'],
                ['balloons', [0, 235, 125, 215], [60, 440], 'float'],
                ['date', [130, 475, 215, 75], [237, 512], 'glow'],
            ],
            'name' => 'Fête de l’Indépendance',
            'summary' => 'Fanions et cocardes orange, blanc, vert, étoiles ; le drapeau ivoirien sur le logo.',
            'period' => ['08-01', '08-07'],
            'ribbon' => ['#f77f00', '#ffffff', '#009e60'],
            'thread' => '#c69e3e',
            'hanging' => ['rosette', 'pennant', 'star', 'rosette', 'pennant', 'star'],
            'sparkles' => [['star', null], ['pennant', null], ['star', null]],
            'bottom' => [['flag', 30, 40, 110, 110], ['rosette', 150, 92, 56, 56], ['star', 210, 112, 28, 28]],
            'garland' => ['pennant'],
            'accessory' => 'flag',
        ],

        'back_to_school' => [
            'image' => true,
            'motion' => 'twinkle',
            'scene' => [
                ['slate', [15, 130, 375, 300], [200, 135], 'tilt'],
                ['pencils', [175, 435, 195, 250], [270, 680], 'tilt'],
                ['globe', [20, 810, 180, 250], [110, 1055], 'tilt'],
                ['apple', [185, 920, 120, 125], [245, 1040], 'float'],
            ],
            'name' => 'Rentrée scolaire',
            'summary' => 'Crayons, livres et étoiles ; une toque de diplômé sur le logo.',
            'period' => ['09-01', '09-30'],
            'ribbon' => ['#1d4ed8', '#f7d36a'],
            'thread' => '#98a2b3',
            'hanging' => ['pencil', 'star', 'book', 'pencil', 'star', 'book'],
            'sparkles' => [['star', null], ['star', null], ['pencil', null]],
            'bottom' => [['books', 20, 60, 120, 90], ['pencil', 150, 70, 26, 80], ['star', 196, 100, 36, 36]],
            'garland' => ['pencil', 'star', 'book'],
            'accessory' => 'grad-cap',
        ],

        'black_friday' => [
            'image' => true,
            'motion' => 'fall',
            'scene' => [
                ['balloon', [288, 62, 126, 148], [350, 205], 'float'],
                ['banner', [35, 325, 380, 135], [225, 392], 'glow'],
                ['tag', [195, 730, 125, 155], [232, 736], 'swing'],
                ['balloon-low', [245, 925, 135, 120], [312, 1040], 'float'],
            ],
            'name' => 'Black Friday',
            'summary' => 'Étiquettes « % », sacs de shopping noirs et étoiles dorées ; une étiquette de prix sur le logo.',
            'period' => 'black_friday',
            'ribbon' => ['#111111', '#d4ad4f'],
            'thread' => '#d4ad4f',
            'hanging' => ['tag', 'star', 'bag', 'tag', 'star', 'bag'],
            'sparkles' => [['confetti', null], ['star', null], ['tag', null]],
            'bottom' => [['bag', 26, 60, 70, 88], ['bag', 98, 82, 54, 68], ['tag', 160, 90, 50, 58], ['star', 212, 112, 26, 26]],
            'garland' => ['tag', 'star', 'bag'],
            'accessory' => 'price-tag',
        ],

    ],

];
