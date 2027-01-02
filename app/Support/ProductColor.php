<?php

namespace App\Support;

final class ProductColor
{
    private const MULTI = ['#d52027', '#ffea00', '#1769c2'];

    /** @var array<string, string|list<string>> */
    private const COLORS = [
        // Whites, off-whites, creams, pearls
        'putih' => '#ffffff', 'white' => '#ffffff', 'whit' => '#ffffff', 'wite' => '#ffffff', 'blanc' => '#ffffff',
        'all white' => '#ffffff', 'triple white' => '#ffffff', 'pure white' => '#ffffff', 'snow white' => '#fafafa',
        'cloud white' => '#f6f7f9', 'snow' => '#fafafa', 'pristine' => '#f7f6f2', 'milk' => '#f7f5f0',
        'off white' => '#f4f1ea', 'broken white' => '#f5f2eb', 'lily white' => '#f7f6f2', 'skull white' => '#f5f5f3',
        'skullwhite' => '#f5f5f3', 'barely white' => '#f2f1ed', 'putih tulang' => '#f4f1ea',
        'putih gading' => '#f4efdf', 'putihgading' => '#f4efdf', 'gading' => '#f4efdf', 'ivory' => '#f4efdf',
        'white sand' => '#e8e0d0', 'vanilla ice' => '#f3ead8', 'pearl city' => '#ece8e1', 'pearl' => '#ece8e1',
        'pearlized' => '#ece8e1', 'opal essence' => '#ece9e4', 'marshmellow' => '#f5f0e8', 'marshmallow' => '#f5f0e8',
        'tofu' => '#f0eadc', 'egret' => '#f3efe6', 'eret' => '#f3efe6', 'oyster' => '#e6dfd3', 'ecru' => '#e8dfc8',
        'eggnog' => '#efe2c6', 'coconut' => '#f4eee4', 'linen' => '#e9e0d2', 'sail' => '#f2ebd9',
        'parchment' => '#ece3cf', 'parchement' => '#ece3cf', 'pachement' => '#ece3cf', 'papyrus' => '#e8dec5',
        'sugar swizzle' => '#f5f0e6', 'antique white' => '#f2e8d5', 'butter creme' => '#f3e5b5',
        'white assylum' => '#f5f4f0', 'white alyssum' => '#f5f4f0', 'w assylm' => '#f5f4f0',
        'foggy dew' => '#d8ddd6', 'seafog' => '#d9e0df', 'scallop shell' => '#f2d8cd', 'scallop shel' => '#f2d8cd', 'scalop' => '#f2d8cd',

        // Blacks, charcoals, dark greys
        'hitam' => '#171717', 'black' => '#171717', 'noir' => '#1a1b1f', 'all black' => '#171717',
        'triple black' => '#171717', 'core black' => '#171717', 'cblack' => '#171717', 'phantom black' => '#1c1d21',
        'jet black' => '#141416', 'jet' => '#18181b', 'carbon black' => '#222428', 'carbon' => '#26292e',
        'vantablack' => '#0d0d0d', 'blacklist' => '#1c1c1e', 'peatblack' => '#1e1d1b', 'ebony' => '#232226',
        'obsidian' => '#1c1f26', 'caviar' => '#1e1f24', 'after dark' => '#1e2028', 'dark night' => '#1a1e29',
        'nightfall' => '#222736', 'night storm' => '#252b38', 'dark coal' => '#2a2c30', 'grim reaper' => '#202226',
        'grim' => '#24262b', 'eclips penumbra' => '#262a35', 'irongate' => '#383c42', 'peppercorn' => '#44413e',
        'charcoal' => '#3b3e45', 'asphalt' => '#44484f', 'graphite' => '#4b4f56', 'mysterious' => '#2c303a',
        'dark grey' => '#595e66', 'dark gray' => '#595e66', 'dk grey' => '#595e66', 'darkgrey' => '#595e66',
        'abu tua' => '#595e66', 'abu gelap' => '#595e66', 'quiet shade' => '#5d6166', 'rhino' => '#5e636b',
        'quarry' => '#6f747c', 'flint' => '#6d6e71', 'shadow' => '#4e535c', 'steel' => '#6d7a89',
        'slate' => '#64748b', 'pewter' => '#7c838a',

        // Light & medium greys, silvers
        'abu' => '#9c9c9c', 'abu-abu' => '#9c9c9c', 'abu abu' => '#9c9c9c', 'grey' => '#9c9c9c',
        'gray' => '#9c9c9c', 'gey' => '#9c9c9c', 'light grey' => '#c7cbd1', 'light gray' => '#c7cbd1',
        'lt grey' => '#c7cbd1', 'lite grey' => '#c7cbd1', 'lightgrey' => '#c7cbd1', 'abu muda' => '#c7cbd1',
        'ash grey' => '#b2b7be', 'ash gray' => '#b2b7be', 'moonlight ash' => '#bfc4cb', 'ash' => '#b2b7be',
        'cool grey' => '#9ca3af', 'neutral grey' => '#9c9c9c', 'high rise' => '#a5aab0', 'micro chip' => '#b8bdc2',
        'folkstone' => '#9ba0a6', 'sterling' => '#c4c8cd', 'chrome' => '#c8cdd2', 'platinum' => '#d4d7dc',
        'mercury' => '#c9cdd1', 'lunar' => '#b5bac0', 'stone' => '#a9a399', 'corestone' => '#8f8a82',
        'stonewash' => '#8a94a0', 'vapor' => '#d7dce0', 'mantle' => '#8d948d', 'petrichor' => '#7d8c8d',
        'fossil' => '#9ea09b', 'wild dove' => '#8b8d91', 'misty' => '#b7c2c8',
        'silver' => '#b9bdc2', 'slver' => '#b9bdc2', 'metalic' => '#b0b5bc', 'metallic' => '#b0b5bc',
        'tint' => '#d8dde3', 'satellite' => '#9da4ac', 'satelite' => '#9da4ac', 'cloud' => '#dde6ee',

        // Blues, navies, cyans, teals, toscas
        'biru tua' => '#172753', 'dark blue' => '#172753', 'dk blue' => '#172753', 'navy blue' => '#172753',
        'noir blue' => '#18223d', 'midnight blue' => '#162140', 'prussian blue' => '#142c4c', 'prussian' => '#142c4c',
        'deep blue' => '#15366b', 'estate blue' => '#25395c', 'sailor blue' => '#1c2d4d', 'dress blue' => '#1c2b4a',
        'corsair' => '#1f3a5c', 'marine blue' => '#1c3f6e', 'ink' => '#1e2742', 'india ink' => '#1f2840',
        'abyssal' => '#152b44', 'citadel' => '#2c4257', 'future dusk' => '#4b4e7c', 'harbor' => '#355c7d',
        'shipyard' => '#2f4b66', 'denim' => '#3b5984', 'royal night' => '#1a2448', 'caspia' => '#1d4f6e',
        'navy' => '#172753', 'dongker' => '#172753', 'midnight' => '#182038', 'nav' => '#172753',
        'royal blue' => '#1e4db7', 'bright royal' => '#1d56d8', 'royal' => '#1e4db7', 'cobalt' => '#1b4cc4',
        'mazarine' => '#21469c', 'regatta' => '#1d5fa7', 'bluebird' => '#2874c5', 'dazzling blue' => '#1e5ec9',
        'dazling blue' => '#1e5ec9', 'methyl blue' => '#1f78c1', 'lyons blue' => '#1d4f8a', 'lyons' => '#1d4f8a',
        'palace blue' => '#2255a4', 'marina' => '#2c6fb3', 'odyssey' => '#234a87', 'oddysey' => '#234a87',
        'mysticblue' => '#34548c', 'airforce' => '#4c6f91', 'benhur' => '#1d4ed8', 'biru' => '#1769c2', 'blue' => '#1769c2',
        'biru muda' => '#79bfe8', 'light blue' => '#79bfe8', 'lt blue' => '#79bfe8', 'blue light' => '#79bfe8',
        'bluelight' => '#79bfe8', 'sky blue' => '#69bdf0', 'sky' => '#69bdf0', 'cloud blue' => '#8ec5e8',
        'cloudblue' => '#8ec5e8', 'baby blue' => '#9ad0f5', 'ice blue' => '#a8def2', 'ice' => '#a8def2',
        'glacier' => '#9ed6e8', 'icicle' => '#b9e4f4', 'icile' => '#b9e4f4', 'arctic' => '#92d3ec',
        'celeste' => '#a6e2e8', 'frosty' => '#b7e1ed', 'frost' => '#c4e5ef', 'crystal' => '#bfe6f2',
        'clear' => '#bfe6f2', 'scandinavian' => '#689ec2', 'winter' => '#b8d7e8', 'antartica' => '#cbe4f0',
        'sailboat' => '#5fa8d3', 'boticelli' => '#92b6c7', 'charlotte' => '#a7e1e8', 'chalotte' => '#a7e1e8',
        'java cyan' => '#00b5d6', 'aqua blue' => '#1cc5dc', 'capri' => '#00b2d6', 'biscay' => '#2998b8',
        'caracao' => '#00a8c6', 'wild caribian' => '#00a8b5', 'cyan' => '#00bcd4', 'aqua' => '#29d0d8',
        'aquarius' => '#2ec5d3', 'aquamarine' => '#5fd8c8', 'turquoise' => '#2fb8ac', 'tosca' => '#2fb8ac',
        'toska' => '#2fb8ac', 'misty teal' => '#4e8d8c', 'teal' => '#1f8a8a', 'patina' => '#5ca99e',
        'pattina' => '#5ca99e', 'amazonite' => '#3fb6a8', 'limpet' => '#79d0c8', 'limped' => '#79d0c8',
        'brook' => '#62b5b5', 'ocean' => '#16779c', 'sea' => '#2c8c99', 'goblin' => '#3e7874',
        'mako' => '#466875', 'indigo' => '#39449a', 'astral aura' => '#363b6b',

        // Greens, limes, olives, mints
        'hijau' => '#378c43', 'green' => '#378c43', 'greeen' => '#378c43', 'neon green' => '#9be81e',
        'volt' => '#c4f01d', 'electricity' => '#d4f224', 'eletricity' => '#d4f224', 'stabilo' => '#c4f01d',
        'acid' => '#b5e61d', 'lime cream' => '#dce88d', 'limecream' => '#dce88d', 'lime' => '#a4d424',
        'citron' => '#cfd629', 'citrun' => '#cfd629', 'citroen' => '#cfd629', 'citrus' => '#d8dc2b',
        'gecko' => '#78c83c', 'pistachio' => '#93c572', 'mint' => '#76d7b0', 'clear mint' => '#8fe3c2',
        'seafoam' => '#8fd9c4', 'nile' => '#83b899', 'jade' => '#2fa37c', 'emerald' => '#1e8f5a',
        'sage' => '#94ab86', 'cactus' => '#5e8554', 'moss' => '#657a44', 'olive' => '#5c6b32',
        'army' => '#4b5a2a', 'camo' => '#576438', 'forest' => '#225937', 'pine' => '#21573b',
        'pineneedle' => '#2a4d36', 'dk pine' => '#1a4530', 'sacramento' => '#194a39', 'jungle' => '#266b48',
        'scarab' => '#255447', 'hijau tua' => '#1e5e32', 'dark green' => '#1e5e32', 'dk green' => '#1e5e32',
        'hijau muda' => '#78c850', 'light green' => '#78c850', 'lt green' => '#78c850', 'hijau botol' => '#1b4d33',

        // Reds, maroons, burgundies, pinks, magentas
        'merah' => '#d52027', 'red' => '#d52027', 'ortred' => '#d92626', 'fury red' => '#d9232e',
        'high risk' => '#d62129', 'highrisk' => '#d62129', 'fiery' => '#e03426', 'crimson' => '#b81d2c',
        'scarlet' => '#d92525', 'poppy' => '#e0312b', 'chilli' => '#c42126', 'chili' => '#c42126',
        'geranium' => '#df3b44', 'poinsettia' => '#cc242b', 'poinsetia' => '#cc242b', 'poisentia' => '#cc242b',
        'pointsettia' => '#cc242b', 'firecracker' => '#df2e26', 'fire blast' => '#e63a24', 'salsa' => '#c9232b',
        'flame' => '#e64522', 'torch' => '#e83b28', 'dragon' => '#c8232c', 'ruby' => '#a81c36',
        'berry' => '#9e2352', 'rhubarb' => '#8c263e', 'burgundy' => '#722031', 'wine' => '#6e1f2f',
        'crushed velvet' => '#5e2348', 'maroon' => '#7d1b24', 'marun' => '#7d1b24', 'bata' => '#b24732',
        'merah tua' => '#8c1921', 'dark red' => '#8c1921', 'merah muda' => '#e9a0be',
        'hot pink' => '#ff3b9a', 'hotpink' => '#ff3b9a', 'shocking pink' => '#fc2d91', 'hot punch' => '#f53878',
        'cotton pink' => '#f4acc7', 'pastel pink' => '#f2b8cf', 'pink glo' => '#ff55a3', 'radiant lotus' => '#e66aa5',
        'flamingo' => '#f2849e', 'chintz' => '#e79bb0', 'fanta' => '#f02c88', 'magenta' => '#d92678',
        'fuchsia' => '#d9268c', 'diva' => '#c72c7c', 'rose' => '#df7a98', 'blush' => '#eba9ba',
        'parfait' => '#e48eb0', 'parfit' => '#e48eb0', 'cabbage' => '#d68fa8', 'pink' => '#e97ca9',

        // Oranges, peaches, corals, salmons
        'oranye' => '#f47e23', 'orange' => '#f47e23', 'oren' => '#f47e23', 'jingga' => '#f47e23',
        'ortrange' => '#f47e23', 'fresh orange' => '#f57c20', 'solar turbo' => '#ff571a', 'solar' => '#ff6a1a',
        'coral' => '#f26b5b', 'salmon' => '#fa8072', 'peach' => '#f6ad8f', 'salem' => '#f4a18c',
        'apricot' => '#f4a261', 'peel' => '#f58a27', 'amber' => '#e5941a', 'honey glaze' => '#d99838',
        'rust' => '#b74e28', 'terracotta' => '#c45b3e', 'burnt achre' => '#b5542b', 'copper' => '#b86b3a',
        'cooper' => '#b86b3a', 'dawn' => '#f2b8a0', 'sunset' => '#f07249',

        // Yellows & golds
        'kuning' => '#ffea00', 'yellow' => '#ffea00', 'yellowish' => '#eedc5b', 'safety yellow' => '#f7e018',
        'flash yellow' => '#f7e21d', 'spectra' => '#f6c915', 'lemon' => '#f4e638', 'lemonade' => '#f5e462',
        'buttercup' => '#f2c94c', 'sahara sun' => '#e8b948', 'mustard' => '#d4a418', 'custard' => '#f2d675',
        'wattle' => '#e6cf3a', 'primrose' => '#f0df58', 'gold' => '#c5a34f', 'emas' => '#c5a34f',
        'champagne' => '#dfd0ad',

        // Purples, lavenders, violets
        'ungu' => '#8357a5', 'purple' => '#8357a5', 'lavender' => '#b497e7', 'lilac' => '#c3a6e8',
        'orchid' => '#b569c2', 'mauve' => '#a87ba3', 'violet' => '#7c4ab8', 'plum' => '#6d2e63',
        'grape' => '#683385', 'cassia' => '#7b4372', 'huckleberry' => '#4f3a65', 'parachute' => '#3c2b4e',
        'ungu tua' => '#562f78', 'ungu muda' => '#b497e7', 'mystic' => '#6e528f', 'dusk' => '#5c5478',
        'galaxy' => '#3a2f63', 'vortex' => '#4b3878', 'iris' => '#645bc2',

        // Browns, beiges, creams, tans
        'cokelat' => '#805438', 'coklat' => '#805438', 'brown' => '#805438', 'mocca' => '#8c664d',
        'mocha' => '#8c664d', 'milo' => '#9c7457', 'macchiato' => '#a87f5a', 'coksu' => '#bfa084',
        'walnut' => '#6b472e', 'sandal wood' => '#b58d67', 'caramel' => '#b5743e', 'bronze' => '#9e6b3b',
        'gum' => '#b9844c', 'tan' => '#c49a6c', 'khaki' => '#bdb085', 'sand' => '#d9cbb3',
        'desert' => '#cba980', 'dessert' => '#cba980', 'almond' => '#dfc5a8', 'navajo' => '#e3c598',
        'mushroom' => '#a69586', 'bean' => '#634232', 'krem' => '#e5d8bf', 'cream' => '#e5d8bf',
        'beige' => '#e5d8bf', 'taupe' => '#9e8f80', 'espresso' => '#4a3228', 'coffee' => '#5c3d2e',

        // Joined Indonesian/English multi-color tokens seen in catalog
        'hitambiru' => ['#171717', '#1769c2'],
        'hitamcoklat' => ['#171717', '#805438'],
        'purplecactus' => ['#8357a5', '#5e8554'],
        'purplecact' => ['#8357a5', '#5e8554'],
        'blueblush' => ['#1769c2', '#eba9ba'],
        'salmoncamo' => ['#fa8072', '#576438'],
        'multicolor' => self::MULTI,
        'multicolour' => self::MULTI,
        'multi' => self::MULTI,
        'rainbow' => self::MULTI,
    ];

    /** @return list<string> */
    public static function swatches(?string $value): array
    {
        $raw = trim((string) $value);
        if ($raw === '' || str_contains($raw, '(') || str_contains($raw, ';') || str_contains($raw, ':')) {
            return [];
        }

        if (preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/i', $raw)) {
            return [strtolower($raw)];
        }

        // Split camelCase boundaries (e.g. "BlueLight" -> "Blue Light") before lowercasing.
        $spaced = preg_replace('/([a-z])([A-Z])/u', '$1 $2', $raw) ?? $raw;
        $name = strtolower(trim(preg_replace('/\s+/u', ' ', $spaced) ?? $spaced));

        if (isset(self::COLORS[$name])) {
            return self::normalizeEntry(self::COLORS[$name]);
        }

        $colors = [];
        foreach (preg_split('~\s*[/,+&|]\s*~u', $name) ?: [] as $part) {
            foreach (self::resolveSegment($part) as $hex) {
                $colors[] = $hex;
            }
        }

        return array_slice(array_values(array_unique($colors)), 0, 4);
    }

    public static function background(?string $value): string
    {
        $colors = self::swatches($value);
        if (count($colors) < 2) {
            return $colors[0] ?? 'transparent';
        }
        $stops = [];
        foreach ($colors as $index => $hex) {
            $stops[] = $hex.' '.round($index * 100 / count($colors), 3).'% '.round(($index + 1) * 100 / count($colors), 3).'%';
        }

        return 'linear-gradient(135deg, '.implode(', ', $stops).')';
    }

    /** @return list<string> */
    private static function resolveSegment(string $segment): array
    {
        $clean = trim(preg_replace('/[._\s]+/u', ' ', $segment) ?? $segment);
        if ($clean === '') {
            return [];
        }

        if (isset(self::COLORS[$clean])) {
            return self::normalizeEntry(self::COLORS[$clean]);
        }

        $words = array_values(array_filter(
            preg_split('/[\s\-]+/u', $clean) ?: [],
            static fn (string $word): bool => $word !== ''
        ));

        $found = [];
        $count = count($words);
        for ($i = 0; $i < $count; $i++) {
            if ($i + 1 < $count) {
                $twoWord = $words[$i].' '.$words[$i + 1];
                if (isset(self::COLORS[$twoWord])) {
                    array_push($found, ...self::normalizeEntry(self::COLORS[$twoWord]));
                    $i++;

                    continue;
                }
            }
            if (isset(self::COLORS[$words[$i]])) {
                array_push($found, ...self::normalizeEntry(self::COLORS[$words[$i]]));
            }
        }

        return $found;
    }

    /**
     * @param  string|list<string>  $entry
     * @return list<string>
     */
    private static function normalizeEntry(string|array $entry): array
    {
        return is_array($entry) ? $entry : [$entry];
    }
}
