# View-only režim pro stránky soutěží

**Datum:** 2026-05-22
**Stránky:** `/soutez/hlavni-soutez/`, `/soutez/soutez-pro-klub/`

## Motivace

Současný stav: uživatel bez zakoupeného produktu vidí na detailu soutěže pouze "lock" obrazovku s výzvou ke koupi. Ceny, zápasy ani výsledky nevidí. To brzdí marketing — návštěvník neví, o co se hraje, jak vypadá tipování, ani kdo vyhrává.

Cíl: každý (i nepřihlášený) vidí všechny záložky soutěže. Interakce s tipováním je ale zablokovaná do doby, než si zakoupí produkt z eshopu. Snížíme tak vstupní bariéru a aktivně motivujeme k zakoupení.

## Rozhodnutí o chování

### Logika přístupu
Beze změny. `tipnijinak_user_has_access_to_competition()` ([inc/template-functions.php:593](../../wp-content/themes/tipni/inc/template-functions.php#L593)) kontroluje, zda má uživatel zakoupený alespoň jeden z produktů propojených se soutěží přes ACF pole `woocommerce_produkt`. Klientův text "stačí zakoupení jednoho libovolného produktu" je marketingová formulace — propojení produktů a soutěží se nastavuje v ACF.

### Stav `is_view_only`
Boolean odvozený v `tipnijinak_prepare_competition_data()`:
- `true`, pokud soutěž má propojený alespoň jeden produkt **a** uživatel k němu nemá přístup (nepřihlášený nebo přihlášený bez nákupu).
- `false`, pokud má přístup, nebo pokud soutěž nemá propojený žádný produkt (volně dostupná).

### Záložka Ceny
Lock obrazovka se odstraňuje úplně. Ceny vidí každý — to je hlavní marketingová hodnota stránky. **Banner s výzvou se v této záložce nezobrazuje**, aby ceny působily jako samostatná atraktivita, ne jako paywall teaser.

### Záložka Tipování
- **Banner** s výzvou nahoře nad obsahem.
- Kola, ligy, zápasy a kurzy se vykreslí stejně jako dnes.
- Tlačítka **1 / 0 / 2** se zobrazí (ne `login-required` placeholder), ale jsou ve "view-only" stavu — vizuálně tlumená.
- Pravý sloupec recap (`.two-columns__column.right.recap`) se nahradí **CTA boxem** s primárním tlačítkem na obchod.
- Tlačítko "Uložit/aktualizovat" a feedback prvky se nezobrazují.

### Záložka Výsledky tipování
- **Banner** s výzvou nahoře.
- Místo seznamu osobních tipů se zobrazí **seznam ukončených zápasů** (stav `ukonceny`) napříč všemi koly, seřazený sestupně podle data. U každého zápasu: domácí — hosté, skóre, výsledek (1/X/2 odvozený ze skóre).
- Statistiky (získané body, úspěšnost) se nezobrazují — pro tohoto uživatele neexistují.

### Záložka Žebříček
Beze změny. Už dnes je viditelná všem.

### Interakce po kliknutí na disabled tipovací tlačítko
Smooth scroll na anchor `#access-banner` v horní části záložky. Žádný modal, žádný toast — minimalistická redirect na banner s CTA. Stejné chování pro tlačítko "Uložit tipy", kdyby zůstalo viditelné.

### CTA cíl
Tlačítko "Zobrazit produkty" v banneru i v CTA boxu pravého sloupce vede na hlavní stránku obchodu: `wc_get_page_id('shop')` přes `get_permalink()`, s fallbackem na `home_url('/obchod/')`.

### Nepřihlášený vs. přihlášený bez produktu
Jednotný flow. Pro oba je `has_access = false` → `is_view_only = true`. Žádný speciální stav "musíte se přihlásit" — nepřihlášený vidí přesně to samé co přihlášený bez produktu. Předpoklad: WooCommerce na checkoutu zvládne registraci.

### Editovatelnost banneru
Text výzvy je editovatelný klientem přes nové ACF pole **per soutěž** (`text_vyzvy_k_zakoupeni` v group_soutez). Pokud klient pole nevyplní, použije se výchozí text v PHP fallback. Důvod per-soutěž: klient může mít v hlavní vs. klubové trochu jiný text. Default text:

> "Pro aktivní tipování na zápasy v obou soutěžích stačí zakoupení pouze jednoho libovolného produktu v našem e-shopu."

## Architektura

### Datová vrstva

**ACF pole** přidané do `wp-content/themes/tipni/acf-json/group_soutez.json`:

| Klíč | Hodnota |
|---|---|
| name | `text_vyzvy_k_zakoupeni` |
| label | `Text výzvy k zakoupení (view-only mode)` |
| type | `textarea` |
| instructions | `Zobrazí se uživatelům bez zakoupeného přístupu v záložkách Tipování a Výsledky tipování. Pokud necháte prázdné, použije se výchozí text.` |
| rows | 3 |
| required | 0 |

**Funkce `tipnijinak_prepare_competition_data()`** ([inc/template-functions.php:18](../../wp-content/themes/tipni/inc/template-functions.php#L18)) — do return arraye přibudou tři klíče:

```php
'is_view_only'   => !$has_access && !empty($product_ids),
'access_message' => tipnijinak_get_access_message($competition_id),
'shop_url'       => tipnijinak_get_shop_url(),
```

Nové helper funkce ve stejném souboru:

```php
function tipnijinak_get_access_message($competition_id) {
    $custom = get_field('text_vyzvy_k_zakoupeni', $competition_id);
    if (!empty(trim($custom))) {
        return $custom;
    }
    return __('Pro aktivní tipování na zápasy v obou soutěžích stačí zakoupení pouze jednoho libovolného produktu v našem e-shopu.', 'tipnijinak');
}

function tipnijinak_get_shop_url() {
    if (function_exists('wc_get_page_id')) {
        $shop_page_id = wc_get_page_id('shop');
        if ($shop_page_id > 0) {
            return get_permalink($shop_page_id);
        }
    }
    return home_url('/obchod/');
}
```

### Template parts

**Nový soubor:** `wp-content/themes/tipni/template-parts/competition/access-banner.php`

Argumenty: `$access_message`, `$shop_url`.

Struktura:
```php
<div id="access-banner" class="access-banner">
    <div class="access-banner__content">
        <p class="access-banner__text"><?php echo nl2br(esc_html($args['access_message'])); ?></p>
        <a href="<?php echo esc_url($args['shop_url']); ?>" class="btn btn-primary access-banner__cta">
            <?php esc_html_e('Zobrazit produkty', 'tipnijinak'); ?>
        </a>
    </div>
</div>
```

### Změny v existujících tab partials

**`prizes-tab.php`** — odstranit celý `if ($is_locked) … else …` blok. Ponechat pouze obsah z `else` větve (sekce O co hrajeme + Další soutěže). Proměnnou `$is_locked` a kontrolu `$args['product_ids']` lze vymazat.

**`betting-tab.php`**:
1. Číst `$is_view_only`, `$access_message`, `$shop_url` z `$args`.
2. Smazat aktuální blok `if ($product_id && !$has_access) { … lock screen … }`.
3. Pokud `$is_view_only`: vykreslit `access-banner` partial nad `.two-columns`.
4. Wrapper `.guessing` dostane další třídu: `<div class="guessing <?php echo $is_view_only ? 'competition-view-only' : ''; ?> …">`.
5. V iteraci přes zápasy: ve view-only módu vykreslit `<div class="odds view-only">` se třemi tlačítky 1/0/2 bez `data-value` atributů (tlačítka jsou v PHP označená, JS handler řeší interakci).
6. Pravý sloupec recap: pokud `$is_view_only`, místo recap obsahu vykreslit:

```html
<div class="view-only-cta">
    <h3>Získej přístup</h3>
    <p>Zakup libovolný produkt a začni tipovat.</p>
    <a href="<?= esc_url($shop_url) ?>" class="btn btn-primary">Zobrazit produkty</a>
</div>
```

7. `submit-tips` tlačítko a `tips-feedback` se ve view-only módu vůbec nevykreslí.

**`results-tab.php`**:
1. Číst `$is_view_only`, `$access_message`, `$shop_url`.
2. Smazat blok `if ($product_id && !$has_access) { … lock screen … }`.
3. Pokud `$is_view_only`:
   - Vykreslit `access-banner` partial nahoře.
   - Vykreslit sekci `.results-public-list` se seznamem ukončených zápasů: iterovat přes `$rounds`, pro každé kolo přes `matches`, filtrovat `status === 'ukonceny'`, sbírat do plochého pole, seřadit sestupně podle data, vykreslit (zápas: čas/datum, týmy s logy, skóre).
4. Jinak (přihlášený s přístupem) — stávající logika beze změny.

### Styly

**`wp-content/themes/tipni/assets/css/single-competition.css`** — přidat:

```css
/* Banner výzvy nad tipováním a výsledky */
.access-banner { padding: 20px 24px; background: var(--primary-light, #eef4ff);
    border-left: 4px solid var(--primary, #2a6df4); border-radius: 8px; margin-bottom: 24px; }
.access-banner__content { display: flex; gap: 16px; align-items: center; flex-wrap: wrap; }
.access-banner__text { margin: 0; flex: 1; min-width: 240px; font-weight: 500; }
.access-banner__cta { white-space: nowrap; }

/* View-only stav tipovacích tlačítek */
.competition-view-only .odds .odds-button { cursor: pointer; opacity: 0.55; }
.competition-view-only .odds .odds-button:hover { opacity: 0.85; }

/* CTA box místo recap sloupce */
.view-only-cta { padding: 24px; background: #fff; border: 1px solid #e5e7eb;
    border-radius: 8px; text-align: center; }
.view-only-cta h3 { margin-top: 0; }

/* Veřejný seznam výsledků (view-only Výsledky tab) */
.results-public-list .match { display: flex; gap: 12px; padding: 12px 0; border-bottom: 1px solid #eee; }
.results-public-list .match-info { flex: 1; display: flex; align-items: center; gap: 8px; }
```

(Konkrétní barvy a hodnoty odladíme podle existujícího themu při implementaci.)

### JS

**`wp-content/themes/tipni/assets/js/single-soutez.js`** — přidat na konec souboru:

```js
(function () {
    const wrapper = document.querySelector('.competition-view-only');
    if (!wrapper) return;

    const banner = document.getElementById('access-banner');
    if (!banner) return;

    const selectors = ['.odds-button', '.submit-tips'];
    wrapper.addEventListener('click', function (e) {
        const target = e.target.closest(selectors.join(','));
        if (!target) return;
        e.preventDefault();
        banner.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
})();
```

Vanilla JS, žádné jQuery — v souladu s globálními pravidly. Single delegated listener pokrývá víc cílů.

## Datový tok

```
                                                       ┌─────────────────────────┐
single-soutez.php                                      │ tipnijinak_prepare_     │
       │                                               │ competition_data()      │
       │  $data = tipnijinak_prepare_competition_data()│                         │
       ├──────────────────────────────────────────────►│ → has_access            │
       │                                               │ → product_ids           │
       │                                               │ → is_view_only ◄── NEW  │
       │                                               │ → access_message ◄ NEW  │
       │                                               │ → shop_url ◄────── NEW  │
       │                                               └─────────────────────────┘
       │
       ├─► get_template_part('template-parts/competition/prizes-tab', null, $data)
       │       (vždy vykreslí ceny, bez ohledu na is_view_only)
       │
       ├─► get_template_part('template-parts/competition/betting-tab', null, $data)
       │       │
       │       ├─ if is_view_only → access-banner partial + view-only odds + view-only-cta
       │       └─ else            → stávající logika (recap, submit, atd.)
       │
       ├─► get_template_part('template-parts/competition/results-tab', null, $data)
       │       │
       │       ├─ if is_view_only → access-banner partial + results-public-list
       │       └─ else            → stávající logika (statistiky + tipy podle kol)
       │
       └─► get_template_part('template-parts/competition/ranking-tab', null, $data)
               (beze změny)
```

## Soubory

| Akce | Soubor |
|---|---|
| Create | `wp-content/themes/tipni/template-parts/competition/access-banner.php` |
| Modify | `wp-content/themes/tipni/acf-json/group_soutez.json` |
| Modify | `wp-content/themes/tipni/inc/template-functions.php` |
| Modify | `wp-content/themes/tipni/template-parts/competition/prizes-tab.php` |
| Modify | `wp-content/themes/tipni/template-parts/competition/betting-tab.php` |
| Modify | `wp-content/themes/tipni/template-parts/competition/results-tab.php` |
| Modify | `wp-content/themes/tipni/assets/css/single-competition.css` |
| Modify | `wp-content/themes/tipni/assets/js/single-soutez.js` |

## Manuální testování

Automatizované testy v projektu nejsou — verifikace probíhá v prohlížeči.

| # | Scénář | Očekávaný výsledek |
|---|---|---|
| 1 | Nepřihlášený / `/soutez/hlavni-soutez/` | Vidí 4 taby. V Tipování banner + zápasy s tlumenými 1/0/2 + CTA v pravém sloupci. Ve Výsledcích banner + seznam ukončených zápasů. Žebříček beze změny. Klik na 1/0/2 → scroll na banner. |
| 2 | Nepřihlášený / `/soutez/soutez-pro-klub/` | Totéž jako #1. |
| 3 | Přihlášený bez zakoupeného produktu | Totéž jako #1. |
| 4 | Přihlášený s produktem propojeným se soutěží | Plný UX. Žádný banner, plně funkční tipovací tlačítka, recap, submit. |
| 5 | Klient v ACF přepíše `text_vyzvy_k_zakoupeni` | Banner zobrazí klientův text. Druhá soutěž (jiná ACF hodnota) zobrazí svůj. |
| 6 | Soutěž bez propojeného produktu (`woocommerce_produkt` prázdné) | Pro každého plný UX, žádný banner, `is_view_only = false`. |
| 7 | Klik "Zobrazit produkty" v banneru | Otevře `/obchod/` (WooCommerce shop page). |
| 8 | Cesta na tab `?tab=guessing` přímým URL ve view-only módu | Banner + view-only obsah, ne lock obrazovka. |

## Co je mimo scope

- Změny logiky `tipnijinak_user_has_access_to_competition()` (např. univerzální produkt-bez-vazby).
- Modal/popup s produkty nebo varianty propagace mimo banner + CTA.
- Změny v ostatních místech, kde se kontroluje `has_access` (např. AJAX endpoint `tipnijinak_save_tips` — server-side check zůstává, nemůže ho obejít žádný klient).
- Změny záložky Žebříček.
- Refactoring stávajícího lock-handling kódu v `prizes-tab.php` — jen ho odstraníme.
