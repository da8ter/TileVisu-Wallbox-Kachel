<?php

declare(strict_types=1);

// Wallbox-Kachel ohne laufendes Symcon: Module Strict, Bild-Hook, Nachrichtenfilter, Payload wie bisher
// (Gegenprobe gegen 24f3ce5).
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/szenarien.php';
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

if (in_array($argv[1] ?? '', ['vergleich', 'nachrichtenfilter', 'abos'], true)) {
    // Gegenprobe: dieselben Schritte mit der Kachel, die WALLBOX_MODULE geladen hat
    file_put_contents($argv[2], json_encode(($argv[1])(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION));
    exit(0);
}

echo '--- Module Strict' . PHP_EOL;
$source = (string) file_get_contents(__DIR__ . '/../Wallbox/module.php');
check(str_starts_with($source, "<?php\n\ndeclare(strict_types=1);\n"), 'strict_types is the first statement');
check(get_parent_class(TileVisuWallboxKachel::class) === 'IPSModuleStrict', 'Module extends IPSModuleStrict');
$untyped = [];
foreach ((new ReflectionClass(TileVisuWallboxKachel::class))->getMethods() as $method) {
    if ($method->getDeclaringClass()->getName() !== TileVisuWallboxKachel::class) {
        continue;
    }
    $typed = $method->hasReturnType();
    foreach ($method->getParameters() as $parameter) {
        $typed = $typed && $parameter->hasType();
    }
    if (!$typed) {
        $untyped[] = $method->getName();
    }
}
check($untyped === [], 'Every module method has typed parameters and a return type');
check(!str_contains($source, '?>'), 'No closing PHP tag');
try {
    (new class extends IPSModuleStrict { public function probe(): void { $this->RegisterPropertyBoolean('X', 1); } })->probe();
    throw new LogicException('int accepted as bool');
} catch (TypeError $e) {
    check(true, 'SDK double enforces strict types (RegisterPropertyBoolean with 1 fails)');
}

world();
variable(101, 2, 'Laden');
$m = tile();
check($m->visualizationType === 1, 'Tile uses the HTML SDK');
check($m->properties['BG_Off'] === true, 'BG_Off is a real Boolean (was registered with 1)');
$m->properties['Status'] = 101;
$runlevel = 0;
$m->ApplyChanges();
check($m->updates === [] && $m->references === [] && $m->messages === [0 => [IPS_KERNELSTARTED]], 'Before KR_READY only the kernel start is awaited');
$runlevel = KR_READY;
$m->MessageSink(0, 0, IPS_KERNELSTARTED, []);
check(count($m->updates) === 1 && !isset($m->messages[0]) && $m->messages === [101 => [VM_UPDATE]] && isset($m->references[101]),
    'Kernel start completes ApplyChanges and leaves no subscription on sender 0');

echo '--- Icon-Baustein' . PHP_EOL;
$moduleHtml = (string) file_get_contents(__DIR__ . '/../Wallbox/module.html');
check(substr_count($moduleHtml, '<!-- symcon-icons-shared: ') === 1 && substr_count($moduleHtml, '<!-- /symcon-icons-shared -->') === 1
    && strpos($moduleHtml, '<!-- symcon-icons-shared: ') < strpos($moduleHtml, '</head>'), 'Shared icon block is built into the head exactly once');
check(preg_match('~<script src="/icons\.js"[^>]*>\s*</script>~', $moduleHtml) === 0, 'The tile no longer loads /icons.js with a script tag of its own');

echo '--- RequestAction und UpdateList' . PHP_EOL;
world();
$m = tile();
$ids = alleVariablen($m);
variable(118, 'Typ 2', 'Typ 2');
$m->properties['Kabel'] = 118;
foreach (['SOCschalter', 'SOC', 'Verriegelung', 'Zugangskontrolle', 'Kabel', 'bgImage', 'Unbekannt', ''] as $ident) {
    try {
        $m->RequestAction($ident, 1);
        throw new LogicException('Ident accepted');
    } catch (Exception $e) {
        check(str_starts_with($e->getMessage(), 'Invalid ident:') && $actions === [], 'RequestAction "' . $ident . '" is rejected and switches nothing (tile switches nothing)');
    }
}
$m->UpdateList(101);
$liste = static fn (array $zeilen): array => [['ProfilAssoziazionen', 'values', json_encode(array_map(static fn (array $z): array =>
    ['AssoziationName' => $z[0], 'AssoziationValue' => $z[1], 'Bildauswahl' => 'goe_aus', 'StatusColor' => $z[2] ?? -1, 'Animation' => 'standby_animation'], $zeilen))]];
check($m->formFields === $liste([['Bereit', 0.0, -1], ['Laden', 2.0, 0x00FF00]]), 'UpdateList fills the status mapping from the profile with its colors (-1 = none, as a number)');
$aufzaehlung = ['PRESENTATION' => '{52D9E126-D7D2-2CBB-5E62-4CF7BA7C5D82}', 'OPTIONS' => json_encode([
    ['Caption' => 'Frei', 'Color' => -1, 'IconActive' => false, 'IconValue' => '', 'Value' => 1],
    ['Caption' => 'Lädt', 'Color' => 0x0080FF, 'IconActive' => false, 'IconValue' => '', 'Value' => 2],
])];
$GLOBALS['variables'][101]['presentation'] = $aufzaehlung;
$m->formFields = [];
$m->UpdateList(101);
check($m->formFields === $liste([['Frei', 1, -1], ['Lädt', 2, 0x0080FF]]), 'UpdateList takes the options and colors of an enumeration presentation (before the profile)');
$GLOBALS['variables'][101]['presentation'] = ['PRESENTATION' => '{3319437D-7CDE-699D-750A-3C6A3841FA75}', 'OPTIONS' => json_encode([
    ['Caption' => 'Aus', 'ColorActive' => false, 'ColorValue' => 0xFF0000, 'Value' => false], ['Caption' => 'An', 'ColorActive' => true, 'ColorValue' => 0x00FF00, 'Value' => true],
])];
$m->formFields = [];
$m->UpdateList(101);
check($m->formFields === $liste([['Aus', false, -1], ['An', true, 0x00FF00]]), 'UpdateList takes the options of a value presentation, a color only when it is active');
$GLOBALS['variables'][101]['presentation'] = ['PRESENTATION' => '{3319437D-7CDE-699D-750A-3C6A3841FA75}', 'OPTIONS' => '[]', 'SUFFIX' => ' %'];
$m->formFields = [];
$m->UpdateList(101);
check($m->formFields === $liste([]), 'A presentation without options gives an empty list (an old profile underneath does not count)');
$intervalle = ['PRESENTATION' => '{3319437D-7CDE-699D-750A-3C6A3841FA75}', 'INTERVALS_ACTIVE' => true, 'INTERVALS' => json_encode([
    ['IntervalMinValue' => 0, 'IntervalMaxValue' => 20, 'ConstantActive' => true, 'ConstantValue' => 'AUS', 'ColorActive' => true, 'ColorValue' => -1],
    ['IntervalMinValue' => 21, 'IntervalMaxValue' => 100, 'ConstantActive' => true, 'ConstantValue' => 'AN', 'ColorActive' => true, 'ColorValue' => 0x00FF00],
    ['IntervalMinValue' => 100.5, 'IntervalMaxValue' => 200, 'ConstantActive' => false, 'ConstantValue' => '', 'ColorActive' => false, 'ColorValue' => 0xFF0000],
])];
$GLOBALS['variables'][101]['presentation'] = $intervalle;
$m->formFields = [];
$m->UpdateList(101);
check($m->formFields === $liste([['AUS', 0, -1], ['AN', 21, 0x00FF00], ['100.5 – 200', 100.5, -1]]), 'UpdateList takes the intervals of a value presentation (name = constant text or range, value = lower bound)');
$GLOBALS['variables'][101]['presentation'] = ['INTERVALS_ACTIVE' => false] + $intervalle;
$m->formFields = [];
$m->UpdateList(101);
check($m->formFields === $liste([]), 'Inactive intervals are ignored');
$GLOBALS['variables'][101]['presentation'] = $intervalle;
$m->properties['Status'] = 101;
$m->properties['ProfilAssoziazionen'] = json_encode([
    ['AssoziationName' => 'AUS', 'AssoziationValue' => 0, 'Bildauswahl' => 'goe_aus', 'StatusColor' => -1, 'Animation' => 'standby_animation'],
    ['AssoziationName' => 'AN', 'AssoziationValue' => 21, 'Bildauswahl' => 'goe_an', 'StatusColor' => 0x00FF00, 'Animation' => 'laden_animation'],
    ['AssoziationName' => 'Rest', 'AssoziationValue' => 100.5, 'Bildauswahl' => 'goe_an', 'StatusColor' => -1, 'Animation' => 'fertig_animation'],
]);
$teile = parts($m);
check($teile['statusRanges'] === [[0, 20, 0], [21, 100, 21], [100.5, 200, '100.5']] && $teile['statusImages'] === ['0' => 'goe_aus', '21' => 'goe_an', '100.5' => 'goe_an'],
    'Tile gets the interval ranges keyed like the mapping rows (fractional lower bound as text, not truncated)');
$GLOBALS['variables'][101]['presentation'] = ['INTERVALS_ACTIVE' => false] + $intervalle;
check(parts($m)['statusRanges'] === null, 'Without active intervals the tile gets no ranges (document as before)');
unset($GLOBALS['variables'][101]['presentation']);
$GLOBALS['variables'][101]['VariableProfile'] = 'Gelöscht';
$m->formFields = [];
$m->UpdateList(101);
check($m->formFields === $liste([]), 'A profile that no longer exists gives an empty list instead of an error');
$m->formFields = [];
$m->UpdateList(99999);
check($m->formFields === $liste([]), 'An unknown variable gives an empty list');

echo '--- Statusfarben und Schriftgrößen' . PHP_EOL;
world();
$m = tile();
alleVariablen($m);
$m->properties['ProfilAssoziazionen'] = json_encode([
    ['AssoziationName' => 'Bereit', 'AssoziationValue' => 0, 'Bildauswahl' => 'goe_aus', 'StatusColor' => '-1'],
    ['AssoziationName' => 'Laden', 'AssoziationValue' => 2, 'Bildauswahl' => 'goe_an', 'StatusColor' => 0xFF0000, 'Animation' => 'laden_animation'],
    ['AssoziationName' => 'Fertig', 'AssoziationValue' => 4, 'Bildauswahl' => 'goe_an', 'StatusColor' => -1, 'Animation' => null],
]);
$m->ApplyChanges();
check(parts($m)['statusColor'] === [0 => '', 2 => '#FF0000', 4 => ''], 'Status colors are CSS colors with #; -1 as text (rows from UpdateList up to 1.1.0) or number means no color');
check(array_intersect_key(latest($m), array_flip(['statusschriftgroesse', 'infoschriftgroesse', 'balkenschriftgroesse', 'programmschriftgroesse']))
    === ['statusschriftgroesse' => 15, 'infoschriftgroesse' => 13, 'balkenschriftgroesse' => 12], 'New tile sends 15/13/12 px and no longer the unused program font size');
$m->properties = array_replace($m->properties, ['StatusSchriftgroesse' => 1.0, 'InfoSchriftgroesse' => 1.5, 'BalkenSchriftgroesse' => 0.2]);
$m->ApplyChanges();
check(array_intersect_key(latest($m), array_flip(['statusschriftgroesse', 'infoschriftgroesse', 'balkenschriftgroesse']))
    === ['statusschriftgroesse' => 12.6, 'infoschriftgroesse' => 17, 'balkenschriftgroesse' => 8], 'Unmigrated em values go out as px (1 em = 12.6 / 11.34 px, at least 8)');
$alt = json_encode(['attributes' => ['ImageHookToken' => 'abc'], 'configuration' => [
    'StatusSchriftgroesse' => 1, 'InfoSchriftgroesse' => 0.8, 'BalkenSchriftgroesse' => 12, 'ProgrammSchriftgroesse' => 1, 'SOC' => 4711]]);
check(json_decode($m->Migrate($alt), true) === ['attributes' => ['ImageHookToken' => 'abc'], 'configuration' => [
    'StatusSchriftgroesse' => 12.6, 'InfoSchriftgroesse' => 9.1, 'BalkenSchriftgroesse' => 12, 'ProgrammSchriftgroesse' => 1, 'SOC' => 4711]],
    'Migrate converts em font sizes to px and leaves px values, the program size and everything else alone');
check($m->Migrate(json_encode(['attributes' => [], 'configuration' => ['StatusSchriftgroesse' => 15, 'InfoSchriftgroesse' => 8]])) === ''
    && $m->Migrate(json_encode(['attributes' => [], 'configuration' => []])) === '', 'Migrate reports no change for px values and missing properties');

echo '--- Werte, die sich nicht als JSON kodieren lassen' . PHP_EOL;
world();
$m = tile();
alleVariablen($m, ['Kabel' => ["Typ \xFF", "Typ \xFF"]]);
$m->ApplyChanges();
check(latest($m)['Kabel'] === "Typ \u{FFFD}" && parts($m)['state']['Kabel'] === "Typ \u{FFFD}", 'Invalid UTF-8 is replaced instead of losing the whole message');
changeValue(103, NAN, 'NAN %');
$m->ApplyChanges();
check(end($m->updates) === '{}' && parts($m)['state'] === [], 'An unencodable value gives {} instead of a TypeError');
$count = count($m->updates);
$m->MessageSink(0, 103, VM_UPDATE, [NAN, true, 45, 1]);
check(count($m->updates) === $count, 'An unencodable update is not sent (no TypeError)');

echo '--- Startwerte sicher im Skriptblock' . PHP_EOL;
$boese = "O'Neil \"x\" \\ Zeile1\nZeile2 </script><script>alert(1)</script> & <b> <!--<script> x";
world();
$m = tile();
alleVariablen($m, ['Kabel' => [$boese, $boese], 'Status' => [2, $boese]]);
$m->ApplyChanges();
$t = parts($m);
check($t['state']['Kabel'] === $boese && $t['state']['status'] === $boese, 'Initial values with quotes, backslash, newline and </script> arrive unchanged');
check(substr_count($t['html'], '</script>') === substr_count($moduleHtml, '</script>') + 3 && preg_match('~[<>&]~', $t['raw']['state']) === 0,
    'No <, > or & of a value in the initial script: it can neither close the script nor hide its end tag (<!--<script>)');
check(json_decode(end($m->updates), true)['Kabel'] === $boese, 'The ApplyChanges message carries the same value as JSON');

echo '--- Phasenzahl nur als Zahl im Skriptblock' . PHP_EOL;
world();
$m = tile();
alleVariablen($m, ['Phasen' => ['1;alert(1)', '1;alert(1)']]);
$m->ApplyChanges();
check(str_contains($m->GetVisualizationTile(), 'var phasecount = null;') && !str_contains($m->GetVisualizationTile(), 'alert(1);'),
    'A text in the phase variable becomes null instead of code in the script');
world();
$m = tile();
alleVariablen($m, ['Phasen' => [3.0, '3']]);
$m->ApplyChanges();
check(str_contains($m->GetVisualizationTile(), 'var phasecount = 3;'), 'A numeric phase count is written as a plain number');

echo '--- Eine Variable in mehreren Eigenschaften' . PHP_EOL;
world();
variable(801, 45, '45 %');
$m = tile(12600);
$m->properties['SOC'] = 801;
$m->properties['ZielSOC'] = 801;
$m->ApplyChanges();
changeValue(801, 50, '50 %');
$vorher = count($m->updates);
$m->MessageSink(0, 801, VM_UPDATE, [50, true, 45, 1]);
$neu = array_map(static fn (string $u): array => array_keys(json_decode($u, true)), array_slice($m->updates, $vorher));
check($neu === [['SOC', 'SOCValue'], ['ZielSOC', 'ZielSOCValue']], 'Every property of the variable gets its update, not only the first');

echo '--- Bild-Hook: Adressen statt Base64' . PHP_EOL;
$root = dirname(__DIR__);
$bytes = static fn (string $path): string => (string) file_get_contents($root . '/' . $path);
world();
$hookAvailable = true;
$h = tile(23456);
check($h->hooks === ['wallboximages/23456'] && $h->buffers['ImageHook'] === '1', 'Image hook is registered natively in Create');
$hookMethod = new ReflectionMethod(TileVisuWallboxKachel::class, 'ProcessHookData');
check($hookMethod->getDeclaringClass()->getName() === TileVisuWallboxKachel::class && $hookMethod->isProtected()
    && (string) $hookMethod->getReturnType() === 'void', 'ProcessHookData is protected and returns void, compatible with the HookInstance overlay');
check($h->attributes['ImageHookToken'] === '', 'No token before ApplyChanges');
alleVariablen($h);
$h->ApplyChanges();
$token = $h->attributes['ImageHookToken'];
check(strlen($token) === 32 && ctype_xdigit($token), 'ApplyChanges creates a 128-bit hook token');
$h->ApplyChanges();
check($h->attributes['ImageHookToken'] === $token, 'Token stays stable across ApplyChanges');
$adresse = static fn (string $key): string => '~\A/hook/wallboximages/23456\?k=' . $key . '&v=[0-9a-f]{16}&t=' . $token . '\z~';
$t = parts($h);
$groesse = ['mit Hook' => strlen($t['html']), 'Voll-Update mit Hook' => strlen(end($h->updates))];
check(preg_match($adresse('goe_aus'), $t['assets']['aus']) === 1 && preg_match($adresse('goe_an'), $t['assets']['an']) === 1, 'Go-e images are hook addresses');
// Übernehmen bei offener Kachel: was sonst nur der Skriptblock trägt, kommt mit der Nachricht aus ApplyChanges
$konfig = latest($h)['config'] ?? null;
check(array_key_first(latest($h)) === 'config' && $konfig['assets'] === ['img_goe_aus' => $t['assets']['aus'], 'img_goe_an' => $t['assets']['an']]
    && $konfig['statusImages'] === $t['statusImages'] && $konfig['statusColor'] === $t['statusColor'] && $konfig['statusAnimation'] === $t['statusAnimation'],
    'ApplyChanges message starts with the tile config: mapping and device images as in the tile document');
check($konfig['unassigned'] === [] && $konfig['noBackground'] === false && $konfig['statusRanges'] === [], 'All fields assigned, default background on, no intervals');
$vorherEigenschaften = $h->properties;
$h->properties = array_replace($h->properties, ['Kabel' => 0, 'Reichweite' => 99999, 'BG_Off' => false]);
$h->ApplyChanges();
check(latest($h)['config']['unassigned'] === ['Kabel', 'Reichweite'] && latest($h)['config']['noBackground'] === true && !isset(latest($h)['image1']),
    'Removed fields and a removed background are announced so the open tile hides them');
$h->properties = $vorherEigenschaften;
$h->ApplyChanges();
check(preg_match($adresse('bg_default'), $t['state']['image1']) === 1 && latest($h)['image1'] === $t['state']['image1'],
    'Default background is the same hook address in the tile and in the ApplyChanges message');
check(!str_contains($t['html'], 'base64,') && !str_contains(implode('', $h->updates), 'base64,'), 'Neither the tile document nor the messages carry Base64');
check(!preg_match('~[\s"\'()\\\\]~', $t['state']['image1']), 'Background address is valid inside an unquoted CSS url()');
foreach ([1 => 'gemini', 2 => 'legacy'] as $auswahl => $name) {
    $h->properties['Bildauswahl'] = $auswahl;
    $t = parts($h);
    check(preg_match($adresse($name . '_aus'), $t['assets']['aus']) === 1 && preg_match($adresse($name . '_an'), $t['assets']['an']) === 1,
        'Image selection ' . $auswahl . ' uses the ' . $name . ' images via the hook');
}
$h->properties['Bildauswahl'] = 3;
$t = parts($h);
check(preg_match($adresse('transparent'), $t['assets']['aus']) === 1 && $t['assets']['an'] === $t['assets']['aus'], 'Custom images without media: transparent placeholder via the hook');
image(501, 'media/an.jpg', 'JPEG-AN');
image(502, 'media/aus.png', 'PNG-AUS');
image(510, 'media/bg.WEBP', 'WEBP-BG');
$h->properties = array_replace($h->properties, ['Bild_An' => 501, 'Bild_Aus' => 502, 'bgImage' => 510]);
$h->ApplyChanges();
$t = parts($h);
check(preg_match($adresse('bild_an'), $t['assets']['an']) === 1 && preg_match($adresse('bild_aus'), $t['assets']['aus']) === 1, 'Custom media images are hook addresses');
check(preg_match($adresse('bgimage'), $t['state']['image1']) === 1 && latest($h)['image1'] === $t['state']['image1'], 'Own background is a hook address');
check(!str_contains($t['html'], 'base64,') && !str_contains(end($h->updates), 'base64,'), 'Media images: no Base64 in the tile document or the message');

echo '--- Auslieferung über den Hook' . PHP_EOL;
$lieferungen = [
    'goe_aus' => ['Wallbox/assets/go_e.webp', 'image/webp'], 'goe_an' => ['Wallbox/assets/go_e_kabel.webp', 'image/webp'],
    'gemini_aus' => ['Wallbox/assets/go_e_gemini.webp', 'image/webp'], 'gemini_an' => ['Wallbox/assets/go_e_gemini_kabel.webp', 'image/webp'],
    'legacy_aus' => ['Wallbox/assets/legacy.webp', 'image/webp'], 'legacy_an' => ['Wallbox/assets/legacy_kabel.webp', 'image/webp'],
    'transparent' => ['imgs/transparent.webp', 'image/webp'], 'bg_default' => ['imgs/kachelhintergrund1.png', 'image/png'],
];
foreach ($lieferungen as $key => [$datei, $mime]) {
    $body = $h->hook(['k' => $key, 't' => $token]);
    check($h->status === 200 && $body === $bytes($datei) && $h->header('Content-Type') === $mime
        && $h->header('Content-Length') === (string) strlen($body), 'Hook delivers ' . $key . ' as ' . $mime);
}
$q = query($t['assets']['an']);
$body = $h->hook($q);
check($h->status === 200 && $body === 'JPEG-AN' && $h->header('Content-Type') === 'image/jpeg', 'Hook delivers the custom image with its type');
check($h->header('Cache-Control') === 'private, max-age=31536000, immutable', 'Current version is cached long, privately');
check($h->header('ETag') === '"' . $q['v'] . '"' && $h->header('X-Content-Type-Options') === 'nosniff', 'ETag is the version, nosniff is set');
check($h->hook(query($t['assets']['aus'])) === 'PNG-AUS' && $h->header('Content-Type') === 'image/png', 'Second custom image is delivered as PNG');
check($h->hook(query($t['state']['image1'])) === 'WEBP-BG' && $h->header('Content-Type') === 'image/webp', 'Own background (WEBP in capitals) is delivered as WebP');
$body = $h->hook($q, ['HTTP_IF_NONE_MATCH' => '"' . $q['v'] . '"']);
check($h->status === 304 && $body === '' && $h->header('Content-Type') === null, 'Matching If-None-Match answers 304 without body');
$body = $h->hook(['k' => 'bild_an', 'v' => 'veraltet', 't' => $token], ['HTTP_IF_NONE_MATCH' => '"' . $q['v'] . '"']);
check($h->status === 200 && $body === 'JPEG-AN' && $h->header('Cache-Control') === 'no-cache', 'Outdated address gets the current image uncached, never 304');
$h->hook(['k' => 'bild_an', 't' => $token]);
check($h->status === 200 && $h->header('Cache-Control') === 'no-cache', 'Address without version is not cached');
image(501, 'media/an.jpg', 'JPEG-NEU');
$neu = parts($h)['assets']['an'];
check($neu !== $t['assets']['an'] && $h->hook(query($neu)) === 'JPEG-NEU', 'Changed media content gets a new address');
check($h->hook($q) === 'JPEG-NEU' && $h->header('Cache-Control') === 'no-cache', 'The old address gets the new content uncached');
foreach (['wrong token' => ['k' => 'goe_an', 't' => str_repeat('0', 32)], 'missing token' => ['k' => 'goe_an'],
    'empty token' => ['k' => 'goe_an', 't' => ''], 'token as array' => ['k' => 'goe_an', 't' => [$token]]] as $label => $get) {
    $body = $h->hook($get);
    check($h->status === 403 && $body === '' && $h->sent === [], 'Hook rejects the request with 403 (' . $label . ')');
}
foreach (['unbekannt', '', '../module.php', 'assets/go_e.webp', 'img_goe_an', 'GOE_AN', 'Status', 'bgImage', 'Bild_An'] as $key) {
    $body = $h->hook(['k' => $key, 't' => $token]);
    check($h->status === 404 && $body === '' && $h->sent === [], 'Unknown key "' . $key . '" is rejected with 404');
}
$h->hook(['k' => ['goe_an'], 't' => $token]);
check($h->status === 404 && $h->sent === [], 'Key as array is rejected with 404');
image(502, 'media/aus.webp', 'WEBP');
image(510, 'ton.wav', 'RIFF', 2);
foreach (['bild_aus' => 'custom image with unsupported type', 'bgimage' => 'media object that is no image'] as $key => $label) {
    $body = $h->hook(['k' => $key, 't' => $token]);
    check($h->status === 404 && $body === '', 'Hook answers 404 for a ' . $label);
}
check(preg_match($adresse('bg_default'), parts($h)['state']['image1']) === 1, 'A background media object that is no image shows the default background as before');
unset($media[501], $media[502], $media[510]);
foreach (['bild_an', 'bild_aus', 'bgimage'] as $key) {
    $h->hook(['k' => $key, 't' => $token]);
    check($h->status === 404, 'Hook answers 404 for "' . $key . '" without media object');
}

echo '--- Rückfall ohne registrierten Hook' . PHP_EOL;
world();
$n = tile(12346);
alleVariablen($n);
$n->ApplyChanges();
check($n->hooks === ['wallboximages/12346'] && $n->buffers['ImageHook'] === '' && $n->attributes['ImageHookToken'] === '', 'Unregistered hook: remembered as inactive, no token');
$t = parts($n);
check($t['assets']['aus'] === 'data:image/webp;base64,' . base64_encode($bytes('Wallbox/assets/go_e.webp'))
    && $t['state']['image1'] === 'data:image/png;base64,' . base64_encode($bytes('imgs/kachelhintergrund1.png')), 'Without hook the images stay data URIs as before');
$groesse['ohne Hook'] = strlen($t['html']);
$n->hook(['k' => 'goe_aus', 't' => '']);
check($n->status === 403, 'Without hook the endpoint answers nothing');

echo '--- Bilder über der Ausgabegrenze bleiben eingebettet' . PHP_EOL;
world();
$hookAvailable = true;
$g = tile(34567);
$g->ApplyChanges();
$gt = $g->attributes['ImageHookToken'];
$options['ScriptOutputBufferLimit'] = 1024 + strlen($bytes('Wallbox/assets/go_e.webp')); // Nutzlast genau go_e.webp
$t = parts($g);
check(str_starts_with($t['assets']['aus'], '/hook/wallboximages/34567?k=goe_aus&'), 'Image exactly at the limit goes through the hook');
check($t['assets']['an'] === 'data:image/webp;base64,' . base64_encode($bytes('Wallbox/assets/go_e_kabel.webp'))
    && $t['state']['image1'] === 'data:image/png;base64,' . base64_encode($bytes('imgs/kachelhintergrund1.png')), 'Larger images stay data URIs');
check($g->hook(['k' => 'goe_aus', 't' => $gt]) === $bytes('Wallbox/assets/go_e.webp'), 'Hook delivers the image at the limit');
$options['ScriptOutputBufferLimit']--;
check(parts($g)['assets']['aus'] === 'data:image/webp;base64,' . base64_encode($bytes('Wallbox/assets/go_e.webp')), 'One byte above the limit stays a data URI');
$options['ScriptOutputBufferLimit']++;
foreach (['goe_an', 'bg_default'] as $key) {
    $body = $g->hook(['k' => $key, 't' => $gt]);
    check($g->status === 404 && $body === '' && $g->sent === [], 'Hook refuses "' . $key . '" above the limit before any output');
}
$options['ScriptOutputBufferLimit'] = 'kaputt';
check(str_starts_with(parts($g)['state']['image1'], '/hook/'), 'An unusable limit falls back to the factory 1 MiB');
unset($options['ScriptOutputBufferLimit']);

echo '--- Nur bei geänderter Nachricht (Wert oder Anzeigetext)' . PHP_EOL;
$zeilen = nachrichtenfilter();
foreach ($zeilen as [$label, $erwartet, $ist]) {
    check($ist === $erwartet, $label . ' (' . $ist . ' messages)');
}

echo '--- Abos und Referenzen nur für zugeordnete Objekte' . PHP_EOL;
$abos = abos();
check(array_keys($abos['abos']) === [702, 701] && array_unique(array_merge(...array_values($abos['abos']))) === [VM_UPDATE],
    'VM_UPDATE only for the two assigned variables');
check(!isset($abos['abos'][0]) && $abos['leer'] === [], 'No VM_UPDATE for sender 0 (it would report every variable in the system to MessageSink)');
check($abos['referenzen'] === [510, 702, 701] && $abos['leerReferenzen'] === [], 'References only for assigned objects');

echo '--- Gegenprobe gegen ' . ALTSTAND . PHP_EOL;
$alt = altstand();
if ($alt === null) {
    echo 'SKIP: ' . ALTSTAND . ' not available, no comparison with the previous tile' . PHP_EOL;
} else {
    try {
        // Nachrichtenfilter: ohne ihn fallen genau die Prüfungen, die keine Nachricht erwarten
        $vorherFilter = imAltstand($alt, 'nachrichtenfilter');
        $fallend = array_column(array_filter($vorherFilter, static fn (array $z): bool => $z[1] !== $z[2]), 0);
        $still = array_column(array_filter($zeilen, static fn (array $z): bool => $z[1] === 0), 0);
        check(count($vorherFilter) === count($zeilen) && $still !== [] && $fallend === $still,
            'Without the filter (' . ALTSTAND . ') exactly the ' . count($still) . ' checks expecting no message fail');

        // Abos: der Altstand meldete VM_UPDATE auch für nicht zugeordnete Eigenschaften (0) an
        $vorherAbos = imAltstand($alt, 'abos');
        check(($vorherAbos['abos'][0] ?? null) === [VM_UPDATE] && $vorherAbos['leer'] === [[VM_UPDATE]],
            ALTSTAND . ' registered VM_UPDATE for sender 0: the check above fails there');
        check($vorherAbos['referenzen'] === $abos['referenzen'] && $vorherAbos['leerReferenzen'] === [], 'References skipped 0 already before and stay the same');

        // Payload wie bisher: dieselben Konfigurationen, Byte für Byte
        $vorher = imAltstand($alt, 'vergleich');
        $nachher = vergleich();
        // Gewollte Abweichung: Schriftgrößen in px (Vorgaben 15/13/12 statt 1 em), ohne programmschriftgroesse, Statusfarbe mit #
        $schriften = ['StatusSchriftgroesse' => 15.0, 'InfoSchriftgroesse' => 13.0, 'BalkenSchriftgroesse' => 12.0];
        check(array_intersect_key($nachher['_eigenschaften'][0], $schriften) === $schriften, 'New font size defaults are px values (15/13/12)');
        $nachher['_eigenschaften'][0] = array_replace($nachher['_eigenschaften'][0], array_fill_keys(array_keys($schriften), 1.0));
        check($nachher['_eigenschaften'] === $vorher['_eigenschaften'], 'Otherwise the same 34 properties with the same types and defaults');
        $ohneSchrift = static function (string $json): string {
            $daten = json_decode($json, true);
            if (!is_array($daten) || !isset($daten['statusschriftgroesse'])) {
                return $json;
            }
            // config: neue Einstellungen aus ApplyChanges (eigene Tests unter „Übernehmen bei offener Kachel“)
            unset($daten['statusschriftgroesse'], $daten['programmschriftgroesse'], $daten['infoschriftgroesse'], $daten['balkenschriftgroesse'], $daten['config']);
            return (string) json_encode($daten, JSON_INVALID_UTF8_SUBSTITUTE);
        };
        $gewollt = static fn (string $tail): string => (string) preg_replace_callback(
            ['~<script>handleMessage\(("(?:[^"\\\\]++|\\\\.)*+")\)</script>\z~s', '~var statusColor = (\{.*?\}|\[\]);~'],
            static fn (array $x): string => str_starts_with($x[0], 'var ')
                ? 'var statusColor = ' . json_encode(array_map(static fn (string $c): string => $c === 'FFFFFFFFFFFFFFFF' ? '' : ltrim($c, '#'), json_decode($x[1], true))) . ';'
                : '<script>handleMessage(' . json_encode($ohneSchrift(json_decode($x[1])), JSON_HEX_TAG | JSON_HEX_AMP) . ')</script>',
            $tail);
        unset($nachher['_eigenschaften'], $vorher['_eigenschaften']);
        check(array_keys($nachher) === array_keys($vorher) && count($nachher) === count(konfigurationen()), 'Both versions ran every configuration');
        // Warnungen des Altstands: undefinierte Variable bei Medien ohne Bild, fehlende Animation aus UpdateList
        $alteWarnungen = array_filter(array_map(static fn (array $k): array => $k['warnungen'], $vorher));
        check(array_keys($alteWarnungen) === ['eigene Bilder ohne Bild', 'Zuordnung aus UpdateList'], 'The previous tile warned in exactly two configurations');
        // Einzige gewollte Abweichung (ohne Hook): der Platzhalter ist eine WebP-Datei und kam bisher als image/png
        $platzhalter = base64_encode($bytes('imgs/transparent.webp'));
        $korrigiert = static fn (string $text): string => str_replace('data:image/png;base64,' . $platzhalter, 'data:image/webp;base64,' . $platzhalter, $text);
        $betroffen = array_keys(array_filter($vorher, static fn (array $k): bool => $korrigiert($k['tail']) !== $k['tail']));
        check($betroffen === ['eigene Bilder ohne Medien', 'Bildauswahl 7, ein eigenes Bild'], 'The placeholder type differs only where the placeholder is shown');
        // Zweite gewollte Abweichung: im Start-Skript stehen <, > und & jetzt maskiert (\u003C, \u003E, \u0026)
        $maskiert = static fn (string $tail): string => (string) preg_replace_callback('~<script>handleMessage\(("(?:[^"\\\\]++|\\\\.)*+")\)</script>\z~s',
            static fn (array $x): string => '<script>handleMessage(' . json_encode(json_decode($x[1]), JSON_HEX_TAG | JSON_HEX_AMP) . ')</script>', $tail);
        $betroffen = array_keys(array_filter($vorher, static fn (array $k): bool => $maskiert($k['tail']) !== $k['tail']));
        check($betroffen === ['Sonderzeichen'], 'The masking changes only the configuration whose values contain <, > or &');
        check(str_contains($vorher['Zuordnung aus UpdateList']['tail'], 'var statusColor = {"2":"FFFFFFFFFFFFFFFF"};'),
            ALTSTAND . ' turned the text "-1" from UpdateList into the invalid color FFFFFFFFFFFFFFFF');
        foreach ($nachher as $name => $konfiguration) {
            check($konfiguration['warnungen'] === [], $name . ': no warning');
            check(array_map($ohneSchrift, $konfiguration['updates']) === array_map($ohneSchrift, $vorher[$name]['updates']),
                $name . ': messages byte for byte as before (apart from the font sizes)');
            check($gewollt($konfiguration['tail']) === $gewollt($maskiert($korrigiert($vorher[$name]['tail']))),
                $name . ': tile document byte for byte as before (apart from font sizes and the # of the status colors)');
        }
        $html = static fn (string $dir): int => strlen((string) file_get_contents($dir . '/Wallbox/module.html'));
        echo 'Kacheldokument ' . ALTSTAND . ' / ohne Hook / mit Hook: ' . ($html($alt) + strlen($vorher['alle Variablen']['tail'])) . ' / '
            . $groesse['ohne Hook'] . ' / ' . $groesse['mit Hook'] . ' Bytes; Voll-Update aus ApplyChanges ' . ALTSTAND . ' / mit Hook: '
            . strlen($vorher['alle Variablen']['updates'][0]) . ' / ' . $groesse['Voll-Update mit Hook'] . ' Bytes' . PHP_EOL;
    } finally {
        aufraeumen($alt);
    }
}
echo 'OK' . PHP_EOL;
