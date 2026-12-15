# MiraQlum Image Optimizer 0.6.5

Önálló WordPress plugin, amely **kizárólag az új képfeltöltéseket** normalizálja, optimalizálja és privacy szempontból ellenőrzi. A meglévő Médiatárhoz nem nyúl.

## Miért létezik?

A plugin egy valós, ismétlődő WordPress-munkafolyamat problémájából született: a különböző forrásból érkező képeket feltöltés előtt újra és újra elő kellett készíteni. Méretezés, formátumkonverzió, privacy metaadatok eltávolítása, sRGB-normalizálás, fájlnév-rendezés és esetenként ALT-előkészítés külön lépéseket és külön eszközöket igényelhet. Sok kép esetén ez jelentős ismétlődő munka.

A MiraQlum Image Optimizer ezt az előkészítést a WordPress feltöltési folyamatába viszi be. A cél nem pusztán a tömörítés, hanem **időmegtakarítás és következetes, ellenőrzött új-képfeltöltési workflow**. A plugin verification-first és fail-closed szemléletű: ahol a kimenet biztonságos állapota nem igazolható, ott nem kezeli csendben sikeresnek a feldolgozást.

Rövid pozicionálás: **It saves time by turning repetitive image preparation into a safe, automatic upload-time workflow.**


## Fő működés

- JPG/JPEG → WebP
- JFIF → valódi MIME-validálás → WebP
- HEIC/HEIF és Canon HIF → dekódolás → WebP, ahol a környezet támogatja
- TIFF/TIF → WebP, ahol a szerver image editor támogatja
- PNG → feltöltéskor kérdezés (WebP / PNG) a Plupload feltöltőben; más útvonalon fallback: PNG
- PNG→WebP esetén méretnövekedés-védelem: ha a WebP nem kisebb, újrakódolt PNG marad
- WebP → újrakódolás/optimalizálás
- statikus GIF → WebP
- animált GIF → változatlan; az animáció megőrzése elsődleges
- adminból állítható WebP-minőség és maximális képméret
- adminból állítható fájlnév-utótag; új telepítésnél alapból a webhely domainjéből képződik (pl. `miraqlum.com` → `miraqlum`)
- opcionális ALT-előtöltés a végleges, normalizált fájlnévből; csak üres ALT esetén, suffix/kiterjesztés nélkül, generikus kameraneveknél automatikus kihagyással
- fájlnév-sanitizálás és WordPress egyedi névkezelés
- EXIF/GPS/IPTC/XMP és szöveges privacy metaadatok eltávolítása
- tényleges kimeneti metadata-ellenőrzés; sikertelen ellenőrzés esetén a feltöltés blokkolódik
- kötelező sRGB-normalizálás; Imagick+LCMS esetén a plugin a mellékelt szabványos sRGB ICC profilra konvertál, majd csak ezt a biztonságos profilt engedi vissza




## 0.6.5 fontos változások

- WordPress.org manuális review kérés alapján a production ZIP-ből eltávolítva a `CHECKSUMS.sha256` belső checksum-manifeszt.
- A checksum továbbra is külső release-validációként készül és dokumentálható, de nem kerül a plugin terjesztési csomagjába.
- Képfeldolgozási, MIME-, privacy-, sRGB-, ALT-, PNG-, parser-, admin-, security- és fordítási működés nem változott.

## 0.6.4 fontos változások

- WordPress.org review-kérés alapján a fordításkezelés átállt a standard WordPress.org language-pack modellre.
- Eltávolítva az explicit `load_plugin_textdomain()` hívás, a saját `load_textdomain()` metódus és a nyelvcsalád-fallback.
- A WordPress.org release ZIP már nem tartalmaz `languages/` könyvtárat, PO/MO/POT fájlokat és `Domain Path` headert.
- A `Text Domain: miraqlum-image-optimizer` változatlanul megmaradt; a gettext forrássztringek angolok.
- A korábbi HU/EN/DE/SK fordításforrásokat projektarchívumban megőrizzük, de nem kerülnek a WordPress.org release ZIP-be.
- A külön `DISCLAIMER.md` kikerült a production ZIP-ből a korábbi Plugin Check `unexpected_markdown_file` warning megszüntetésére; a lényegi jogi/felelősségi tájékoztató az admin felületen és a readme-ben megmarad.
- A plugin leírása egyértelműbben dokumentálja a valós problémát: az ismétlődő, feltöltés előtti kép-előkészítési munka kiváltását.
- A megkülönböztetett megközelítés: new-upload-only, helyi feldolgozás, verification-first és fail-closed kimenetellenőrzés.
- Képfeldolgozási, MIME-, privacy-, sRGB-, ALT-, PNG-, parser- és safety-limit működés nem változott.

## 0.6.3 fontos változások

- WordPress.org beadási metaadat-javítás: a `Plugin URI` fejléc eltávolítva, mert azonos volt az `Author URI` értékével, amit a WordPress.org beadási ellenőrzése nem enged.
- Az `Author URI` változatlanul `https://miraqlum.com`.
- Képfeldolgozási, security-, privacy-, sRGB-, ALT-, PNG- vagy adminműködés nem változott.


## 0.6.2 fontos változások

- Javítva a WebP privacy-verifikáció lezárása: a szabályos RIFF/WebP fájl a RIFF-fejlécben deklarált fájlhatáron sikeresen lezárul, nem kap téves parser-hibát.
- Szigorú RIFF deklaráltméret-ellenőrzés került a WebP parserbe; a csonkolt, túlméretezett vagy utólagos többletadatot tartalmazó konténerek továbbra is fail-closed módon hibára futnak.
- Ezzel helyreáll a közös WebP-kimeneti útvonal: JPG/JPEG → WebP, JFIF → WebP és PNG → WebP.
- A PNG döntési kérdés szövege egyértelműbb: „Átkonvertálom WebP-be” / „Megtartom a PNG-t”.
- A MIME-, privacy-, sRGB-, ALT-, admin-megjelenési és nem interaktív PNG fallback logika változatlan.

## 0.6.1 fontos változások

- Javítva a feltöltéskori PNG-döntési kérdés a WordPress Plupload-alapú médiafeltöltőiben, beleértve a Médiatár rácsnézetét és a Média → Új médiafájl hozzáadása útvonalat.
- A javítás a Plupload támogatott `preinit` eseménybekötését használja a korábbi, ténylegesen nem létező prototípus-`init` módosítás helyett.
- Ha nincs támogatott interaktív feltöltési út vagy nincs felhasználói döntés, a biztonságos fallback változatlanul PNG megtartása.
- MIME-validálás, privacy-tisztítás, sRGB-normalizálás, ALT-előtöltés, konverziós szabályok, PNG méretnövekedés-védelem és admin megjelenés nem változott.

## 0.6.0 fontos változások

- WordPress.org publikációs előkészítés; a képfeldolgozási, privacy-, sRGB-, PNG-, ALT- és biztonsági működés szándékosan változatlan.
- A gettext forrássztringek angol alapnyelvre kerültek a WordPress.org / GlotPress kompatibilitás miatt; a magyar, német és szlovák fordítás megmaradt.
- A `readme.txt` angol nyelvű lett, és a címkék száma 5-re csökkent.
- A placeholderes fordítási sztringek megkapták a WordPress által kért `translators:` kommenteket.
- Az admin státuszcímkék escapingje a tényleges output pontra került; a megjelenés változatlan.
- A korlátozott, seekelhető bináris parser-olvasások PHPCS-kivétele dokumentált; a parser működése nem változott.
- A belső `PROJECT-DOCUMENTATION.md` a WordPress.org kiadási ZIP helyett külön projektfájlként marad meg.

## 0.5.0 fontos változások

- Visszakerült a márkázott adminfejléc: MiraQlum logó, aktuális verzió, szerző: **Márkus Péter**, kattintható `miraqlum.com` link.
- A plugin header szerzője `Márkus Péter`; Author URI és Plugin URI: `https://miraqlum.com`.
- A plugin beállítási oldalán visszafogott MiraQlum brand blokk jelenik meg; a publikus frontenden továbbra sincs kötelező credit vagy link.
- Beépített teljes magyar, angol, német és szlovák admin- és hibaüzenet-fordítások (`PO/MO`) kerültek a csomagba. A WordPress aktuális nyelve alapján automatikusan a megfelelő nyelv jelenik meg; angol/német locale-variánsoknál nyelvcsalád fallback működik.
- Új telepítésnél a fájlnév-utótag alapértéke automatikusan a webhely domainjéből készül, például `miraqlum.com` → `miraqlum`, `akarmi-weboldal.hu` → `akarmi-weboldal`. A felhasználó által mentett suffixet frissítéskor nem írja felül.
- Beállítási oldali jogi és felelősségi tájékoztató került be checkbox nélkül, valamint külön `DISCLAIMER.md` négy nyelven.
- A plugin sorában közvetlen **Beállítások** és `MiraQlum.com` adminlink érhető el.
- A 0.4.1 hardening, ALT, privacy, sRGB, HIF/HEIC/HEIF, TIFF és PNG fallback működés változatlan maradt.

## 0.4.1 fontos változások

- Teljes WordPress gettext/i18n előkészítés: a felhasználói felületi és hibaüzenetek fordítható sztringek lettek a `miraqlum-image-optimizer` text domain alatt.
- `Domain Path: /languages`, explicit `load_plugin_textdomain()` és `languages/miraqlum-image-optimizer.pot` fordítási sablon.
- A PNG feltöltési JavaScript kérdések is PHP-ból, fordítható sztringként érkeznek.
- ALT-heurisztika javítás: a kötőjel nélküli kamera-nevek (`DSC00001`, `IMG1234`, stb.) már nem kerülnek automatikusan ALT-ba.
- macOS/általános `Screenshot ...` fájlnevek generikusnak minősülnek, ezért nem készül belőlük értelmetlen ALT.
- Bináris WebP/PNG/JPEG parserek hardeningje: korlátos payload-olvasás, tényleges hátralévő fájlméret ellenőrzés, túlméretezett vagy csonka chunk esetén fail-closed parser státusz.
- A külső release ZIP neve innentől mindig verziózott: `miraqlum-image-optimizer-<verzió>.zip`; a ZIP-en belüli mappa és fő pluginfájl változatlan.

## 0.4.0 fontos változások

- Új, adminból kapcsolható **ALT előtöltése fájlnévből** funkció; alapértelmezetten bekapcsolva.
- Csak üres WordPress ALT mezőt tölt ki, meglévő ALT-ot soha nem ír felül.
- A végleges fájlnévből eltávolítja a kiterjesztést, a beállított suffixet és az utána álló WordPress egyediségszámot (pl. `-1`).
- A kötőjeleket/szóközöket olvasható ALT-szöveggé alakítja.
- Generikus kameraneveknél (`IMG_1234`, `DSC_9876`, `MG_2456`, számozott screenshot stb.) nem generál értelmetlen ALT-ot.
- A Médiatár optimalizálási riportja jelzi, hogy az ALT előtöltés megtörtént, kimaradt, ki volt kapcsolva, vagy már létezett ALT.
- A Canon `.HIF`, sRGB-normalizálás, privacy-verifikáció, TIFF és PNG size-guard változatlanul megmaradt.

## 0.3.0 fontos változások

- Kötelező sRGB-normalizálási réteg került a feldolgozási láncba.
- Új `assets/srgb.icc` fájl: a plugin saját, ismert sRGB profilja.
- Imagick + LCMS esetén profil-alapú színkonverzió történik, majd a privacy-tisztítás után kizárólag a szabványos sRGB ICC kerül vissza.
- GD-only környezetben csak ICC nélküli vagy igazolt sRGB bemenet folytatható automatikusan; ismeretlen / nem-sRGB profil esetén a plugin fail-closed módon leáll.
- Az admin környezeti státuszában megjelenik az LCMS színprofil-konverzió elérhetősége.
- A Médiatár riport külön jelzi az sRGB-normalizálás és a szabványos sRGB ICC állapotát.
- WebP, PNG és JPEG esetén a kimeneti ICC profil binárisan is ellenőrizhető.
- A Canon `.HIF` külön, explicit támogatott kiterjesztésként szerepel. A `.HIF` a Canon HEIF állókép-kiterjesztése.
- A korábbi 0.2.0 privacy, TIFF, PNG size-guard és új-feltöltés-only biztonsági finomhangolások változatlanul megmaradtak.

## Fordítási modell 0.6.4-től

- Forrásnyelv: angol.
- Text domain: `miraqlum-image-optimizer`.
- WordPress.org kiadásnál nincs explicit `load_plugin_textdomain()` és nincs csomagolt PO/MO/POT.
- A fordításokat a `translate.wordpress.org` és a WordPress language-pack rendszer kezeli.
- A korábbi saját locale-family fallback megszűnt; egy adott locale addig angol forrásszöveget láthat, amíg nincs hozzá elérhető WordPress.org language pack.
- A 0.6.3-ig elkészült HU/EN/DE/SK fordítások archiválva maradnak projektforrásként.

## Biztonsági elvek

- explicit képkiterjesztés-allowlist;
- kiterjesztés + valódi MIME ellenőrzés;
- `upload_files` WordPress capability;
- Settings API és szerveroldali input validation;
- pixelszám- és inputfájl-limit;
- dekódolás és újrakódolás;
- SVG nincs engedélyezve;
- új kimenet validálása a forrás törlése előtt;
- metadata cleanup eredményének utólagos ellenőrzése;
- félkész/ellenőrizetlen output nem kerülhet a Médiatárba.

## Ismert korlátok

- A PNG kérdés a klasszikus/Plupload-alapú WordPress feltöltőben működik; más upload útvonalon az `ask` mód fallbackje PNG-megtartás.
- HEIC/HEIF/Canon HIF és TIFF támogatás függ a böngésző/WordPress 7.1 pipeline és/vagy a szerver Imagick/image editor támogatásától.
- Canon RAW CR2/CR3 nincs támogatva; ezek valódi RAW-előhívást igényelnek.
- Animált GIF-et a plugin nem konvertál saját maga.

## Frissítési szabály

A plugin mappa/slug mindig:

`miraqlum-image-optimizer/`

A fő pluginfájl mindig:

`miraqlum-image-optimizer.php`

A külső kiadási ZIP neve mindig tartalmazza az aktuális verziót, például:

`miraqlum-image-optimizer-0.6.5.zip`

A ZIP-en belüli mappa és fő pluginfájl változatlan marad. A `Version:` mező minden release-nél emelkedik, ezért a WordPress ugyanazon plugin új verziójaként tudja lecserélni a telepített példányt.

## Jogi tájékoztató

A plugin GPL-2.0-or-later licenc alatt, „as is” alapon kerül biztosításra. A lényegi jogi és felelősségi tájékoztató a beállítási oldalon és a WordPress.org readme-ben is szerepel.
