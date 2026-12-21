<?php
// Nokian seurakunnan seuraavat tapahtumat. Vaatii PHP 7.4+ sekä curl- ja dom-laajennukset.
const LAHDE   = 'https://nokianseurakunta.fi/tapahtumat/';
const TTL     = 900; // välimuistin ikä sekunteina

date_default_timezone_set('Europe/Helsinki');

function hae(string $url): ?string {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'Tapahtumanaytto/1.0']);
    $html = curl_exec($c);
    return ($html !== false && curl_getinfo($c, CURLINFO_HTTP_CODE) === 200) ? $html : null;
}

function xpath(string $html): DOMXPath {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($dom);
}

function siisti(string $s): string { return trim(preg_replace('/\s+/u', ' ', $s)); }

function jasenna(string $html): array {
    $xp = xpath($html);
    $tulos = [];
    foreach ($xp->query('//div[contains(@class,"teaser--pwd_event")]') as $k) {
        $a = $xp->query('.//a[contains(@class,"teaser__link")]', $k)->item(0);
        if (!$a) continue;
        $meta = $xp->query('.//div[contains(@class,"event__meta")]', $k);
        $tulos[] = [
            'url'    => $a->getAttribute('href'),
            'nimi'   => siisti($a->textContent),
            'aika'   => $meta->item(0) ? siisti($meta->item(0)->textContent) : '',
            'paikka' => $meta->item(1) ? siisti($meta->item(1)->textContent) : '',
        ];
    }
    return $tulos;
}

// Osoite ja kuvaus tapahtuman omalta sivulta.
function lisatiedot(string $url): array {
    $html = hae($url);
    if ($html === null) return ['osoite' => '', 'kuvaus' => ''];
    $xp = xpath($html);
    $osoite = siisti($xp->evaluate('string(//h2[normalize-space()="Sijainti"]/following-sibling::div[1])'));
    $osat = [];
    $n = $xp->query('//p[contains(@class,"post__excerpt")]')->item(0);
    for (; $n; $n = $n->nextSibling) {
        if ($n instanceof DOMElement) {
            if ($n->nodeName !== 'p') break;
            $osat[] = siisti($n->textContent);
        }
    }
    $kuvaus = siisti(implode(' ', $osat));
    // Pitkä kuvaus lyhennetään sanan kohdalta.
    if (preg_match('/^(.{220}\S*)\s/u', $kuvaus, $m)) $kuvaus = $m[1] . '…';
    return ['osoite' => $osoite, 'kuvaus' => $kuvaus];
}

function tapahtumat(): array {
    $muisti = __DIR__ . '/tapahtumat-cache-v2.json';
    $vanha = is_file($muisti) ? json_decode(file_get_contents($muisti), true) : null;
    if ($vanha && time() - filemtime($muisti) < TTL) return $vanha;

    $html = hae(LAHDE);
    $lista = $html === null ? [] : jasenna($html);
    if (!$lista) return $vanha ?: []; // haku epäonnistui: näytetään edellinen lista
    foreach ($lista as &$t) $t += lisatiedot($t['url']);
    unset($t);
    file_put_contents($muisti, json_encode($lista), LOCK_EX);
    return $lista;
}

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
$lista = tapahtumat();
?>
<!DOCTYPE html>
<html lang="fi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="<?= TTL ?>">
<title>Tulevat tapahtumat – Nokian seurakunta</title>
<style>
  :root { --tausta:#fff; --teksti:#1d2440; --korostus:#8a6a1f; --viiva:#d9dbe4; }
  @media (prefers-color-scheme: dark) {
    :root { --tausta:#141a33; --teksti:#f3f3f7; --korostus:#dcbc6a; --viiva:#323a5c; }
  }
  body { margin:0; background:var(--tausta); color:var(--teksti); font:1.05rem/1.4 system-ui, sans-serif; }
  main { max-width:46rem; margin:auto; padding:1.5rem; }
  h1 { font:600 2rem Georgia, serif; border-bottom:3px solid var(--korostus); padding-bottom:.5rem; }
  ol { list-style:none; margin:0; padding:0; }
  li { display:grid; grid-template-columns:11rem 1fr; gap:1rem; padding:.9rem 0; border-bottom:1px solid var(--viiva); }
  time { color:var(--korostus); font-weight:700; font-variant-numeric:tabular-nums; }
  a { color:inherit; font-weight:600; }
  p { margin:.2rem 0 0; }
  @media (max-width:32rem) { li { grid-template-columns:1fr; gap:.2rem; } }
</style>
</head>
<body>
<main>
  <h1>Tulevat tapahtumat</h1>
  <?php if (!$lista): ?>
    <p>Tapahtumia ei juuri nyt saada haettua. Katso <a href="<?= LAHDE ?>">tapahtumasivu</a>.</p>
  <?php else: ?>
  <ol>
    <?php foreach ($lista as $t): ?>
    <li>
      <time><?= e($t['aika']) ?></time>
      <div><a href="<?= e($t['url']) ?>"><?= e($t['nimi']) ?></a><p><?= e($t['paikka']) ?><?= !empty($t['osoite']) ? ', ' . e($t['osoite']) : '' ?></p><p><?= e($t['kuvaus'] ?? '') ?></p></div>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
</main>
</body>
</html>
