# View-only režim soutěží — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Nahradit lock obrazovky na detailu soutěže view-only režimem, kde i návštěvník bez zakoupeného produktu vidí všechny záložky (ceny, zápasy, výsledky), ale nemůže aktivně tipovat — banner + CTA na obchod ho motivuje k nákupu.

**Architecture:** Boolean flag `is_view_only` se odvodí ve sdílené datové funkci `tipnijinak_prepare_competition_data()` a předá se do tab partials. Banner je sdílený template part, který se includuje v Tipování a Výsledcích. Disabled tipovací tlačítka jsou vizuálně tlumená CSS třídou na wrapperu; klik na ně JavaScript přesměruje scroll na banner. Lock obrazovky se odstraňují.

**Tech Stack:** WordPress 5.8+, PHP 7.4+, vanilla JS, ACF PRO, WooCommerce. Žádný build pipeline. Spec: `docs/superpowers/specs/2026-05-22-view-only-competition-design.md`.

**Note on testing:** Projekt nemá automatizovaný test suite ([CLAUDE.md](../../CLAUDE.md)). Místo unit testů používá každý task **acceptance criteria + manuální verifikaci v prohlížeči**. Předpoklad: lokální WordPress install s aktivovaným themem tipni, ACF PRO, WooCommerce a alespoň jednou soutěží propojenou s produktem.

---

## File Structure

| Akce | Cesta | Odpovědnost |
|---|---|---|
| Create | `wp-content/themes/tipni/template-parts/competition/access-banner.php` | Vykreslit banner s textem výzvy a CTA tlačítkem na obchod. Anchor pro scroll. |
| Modify | `wp-content/themes/tipni/acf-json/group_soutez.json` | Přidat ACF pole `text_vyzvy_k_zakoupeni` (per-soutěž text výzvy). |
| Modify | `wp-content/themes/tipni/inc/template-functions.php` | Helpers `tipnijinak_get_access_message()`, `tipnijinak_get_shop_url()`. `prepare_competition_data()` přidá `is_view_only`, `access_message`, `shop_url`. |
| Modify | `wp-content/themes/tipni/template-parts/competition/prizes-tab.php` | Odstranit lock obrazovku — ceny vidí všichni. |
| Modify | `wp-content/themes/tipni/template-parts/competition/betting-tab.php` | Nahradit lock blok view-only módem: banner nahoře + view-only odds + CTA box v recap sloupci. |
| Modify | `wp-content/themes/tipni/template-parts/competition/results-tab.php` | Nahradit lock blok view-only módem: banner + seznam ukončených zápasů. |
| Modify | `wp-content/themes/tipni/assets/css/single-competition.css` | Styly pro banner, view-only odds, CTA box, results-public-list. |
| Modify | `wp-content/themes/tipni/assets/js/single-soutez.js` | Scroll-to-banner click handler v view-only módu. |

---

## Task 1: ACF pole `text_vyzvy_k_zakoupeni`

**Files:**
- Modify: `wp-content/themes/tipni/acf-json/group_soutez.json` (insert after `field_woocommerce_produkt` block ending around line 69, before `field_kola_souteze` at line 71)

**Acceptance criteria:** V admin editaci soutěže existuje textarea pole "Text výzvy k zakoupení (view-only mode)" za polem "WooCommerce produkty". Pole je volitelné a má 3 řádky.

- [ ] **Step 1: Najít přesné místo pro vložení**

Otevři `wp-content/themes/tipni/acf-json/group_soutez.json` a najdi blok `field_woocommerce_produkt`. Skončí na řádku okolo 69 (`"ui": 1\n        },`). Hned za ním (a před `{` blokem `field_kola_souteze`) bude nový field block.

- [ ] **Step 2: Vložit ACF pole**

Vlož tento JSON block za uzavírací `},` bloku `field_woocommerce_produkt`:

```json
{
    "key": "field_text_vyzvy_k_zakoupeni",
    "label": "Text výzvy k zakoupení (view-only mode)",
    "name": "text_vyzvy_k_zakoupeni",
    "aria-label": "",
    "type": "textarea",
    "instructions": "Zobrazí se uživatelům bez zakoupeného přístupu v záložkách Tipování a Výsledky tipování. Pokud necháte prázdné, použije se výchozí text.",
    "required": 0,
    "conditional_logic": 0,
    "wrapper": {
        "width": "",
        "class": "",
        "id": ""
    },
    "default_value": "",
    "placeholder": "",
    "maxlength": "",
    "rows": 3,
    "new_lines": ""
},
```

- [ ] **Step 3: Aktualizovat timestamp `modified`**

Na konci souboru je `"modified": 1778654740`. Změň hodnotu na aktuální Unix timestamp:

```bash
date +%s
```

Použij výstup příkazu jako novou hodnotu `"modified": <timestamp>`.

- [ ] **Step 4: Ověřit validitu JSON**

Spusť:

```bash
python3 -c "import json; json.load(open('wp-content/themes/tipni/acf-json/group_soutez.json'))" && echo OK
```

Expected: `OK`.

- [ ] **Step 5: Manuální verifikace v adminu**

Otevři WordPress admin → Soutěže → libovolná soutěž. V ACF field group "Informace o soutěži" by se mělo objevit nové pole "Text výzvy k zakoupení (view-only mode)" jako textarea (3 řádky).

Pokud se neobjeví, ACF nesynchronizoval JSON — klikni v admin na ACF → Field Groups, najdi "Informace o soutěži", měla by mít stav "Sync Available" → potvrď sync.

- [ ] **Step 6: Commit**

```bash
git add wp-content/themes/tipni/acf-json/group_soutez.json
git commit -m "feat(soutez): add ACF field for view-only access message"
```

---

## Task 2: Helper funkce a rozšíření `prepare_competition_data()`

**Files:**
- Modify: `wp-content/themes/tipni/inc/template-functions.php` (add helpers after `tipnijinak_get_competition_product_ids()` at line 666; modify `tipnijinak_prepare_competition_data()` return array starting at line 102)

**Acceptance criteria:** Funkce `tipnijinak_get_access_message($competition_id)` vrátí ACF hodnotu nebo fallback text. `tipnijinak_get_shop_url()` vrátí URL WooCommerce shop stránky nebo `/obchod/`. `tipnijinak_prepare_competition_data()` vrátí navíc klíče `is_view_only`, `access_message`, `shop_url`.

- [ ] **Step 1: Přidat helper `tipnijinak_get_access_message`**

V `wp-content/themes/tipni/inc/template-functions.php` najdi konec funkce `tipnijinak_get_competition_product_ids` (řádek 666, uzavírací `}`). Hned za ní přidej:

```php
/**
 * Vrátí text výzvy k zakoupení produktu pro view-only mód.
 * Pokud má soutěž vyplněné vlastní pole, vrátí ho. Jinak fallback.
 *
 * @param int $competition_id ID soutěže
 * @return string
 */
function tipnijinak_get_access_message($competition_id) {
    $custom = get_field('text_vyzvy_k_zakoupeni', $competition_id);
    if (is_string($custom) && trim($custom) !== '') {
        return $custom;
    }
    return __('Pro aktivní tipování na zápasy v obou soutěžích stačí zakoupení pouze jednoho libovolného produktu v našem e-shopu.', 'tipnijinak');
}

/**
 * Vrátí URL WooCommerce shop stránky pro CTA tlačítka.
 * Fallback na /obchod/ pokud WooCommerce není aktivní.
 *
 * @return string
 */
function tipnijinak_get_shop_url() {
    if (function_exists('wc_get_page_id')) {
        $shop_page_id = wc_get_page_id('shop');
        if ($shop_page_id > 0) {
            $permalink = get_permalink($shop_page_id);
            if ($permalink) {
                return $permalink;
            }
        }
    }
    return home_url('/obchod/');
}
```

- [ ] **Step 2: Rozšířit return array v `tipnijinak_prepare_competition_data`**

V téže souboru najdi `tipnijinak_prepare_competition_data` (řádek 18). Před `return array(` (řádek 102) přidej výpočet nových klíčů:

Najdi tento blok (kolem řádku 76-78):

```php
    $product_ids = tipnijinak_get_competition_product_ids($competition_id);
    $product_id = !empty($product_ids) ? $product_ids[0] : 0; // zpětná kompatibilita pro betting-tab/results-tab
    $has_access = tipnijinak_user_has_access_to_competition($competition_id);
```

Hned **za** něj (nový řádek, před komentářem o `Main competition sums points`) přidej:

```php
    $is_view_only = !$has_access && !empty($product_ids);
    $access_message = tipnijinak_get_access_message($competition_id);
    $shop_url = tipnijinak_get_shop_url();
```

- [ ] **Step 3: Přidat klíče do return array**

V téže funkci najdi `return array(` (řádek 102) a uvnitř něj přidej tři řádky před uzavírací `);`. Místo:

```php
        'leaderboard_has_next' => $leaderboard_has_next,
        'active_tab' => $active_tab
    );
```

Použij:

```php
        'leaderboard_has_next' => $leaderboard_has_next,
        'active_tab' => $active_tab,
        'is_view_only' => $is_view_only,
        'access_message' => $access_message,
        'shop_url' => $shop_url
    );
```

(Pozor na čárku za `$active_tab` — musí se přidat.)

- [ ] **Step 4: Smoke check, že PHP nehází fatal**

Otevři libovolnou stránku soutěže v prohlížeči (např. `/soutez/hlavni-soutez/`) a ověř, že se renderuje normálně bez fatal erroru. (Funkce se zatím nikde nepoužívají, ale chybný syntax by stránku rozbil.)

PHP lint check:

```bash
php -l wp-content/themes/tipni/inc/template-functions.php
```

Expected: `No syntax errors detected`.

- [ ] **Step 5: Commit**

```bash
git add wp-content/themes/tipni/inc/template-functions.php
git commit -m "feat(soutez): add view-only state and helpers to competition data"
```

---

## Task 3: Sdílený template part — access banner

**Files:**
- Create: `wp-content/themes/tipni/template-parts/competition/access-banner.php`

**Acceptance criteria:** Nový partial se dá includovat přes `get_template_part('template-parts/competition/access-banner', null, ['access_message' => '...', 'shop_url' => '...'])`. Vykreslí HTML banneru s anchor `#access-banner`.

- [ ] **Step 1: Vytvořit soubor `access-banner.php`**

Vytvoř nový soubor `wp-content/themes/tipni/template-parts/competition/access-banner.php` s obsahem:

```php
<?php
/**
 * Template part for displaying access banner in view-only mode.
 *
 * Args:
 *   string $access_message  Text výzvy (HTML escaped + nl2br).
 *   string $shop_url        URL pro CTA tlačítko.
 *
 * @package TipniJinak
 */

if (!defined('ABSPATH')) {
    exit;
}

$access_message = isset($args['access_message']) ? $args['access_message'] : '';
$shop_url = isset($args['shop_url']) ? $args['shop_url'] : home_url('/obchod/');
?>
<div id="access-banner" class="access-banner">
    <div class="access-banner__content">
        <p class="access-banner__text"><?php echo nl2br(esc_html($access_message)); ?></p>
        <a href="<?php echo esc_url($shop_url); ?>" class="btn btn-primary access-banner__cta">
            <?php esc_html_e('Zobrazit produkty', 'tipnijinak'); ?>
        </a>
    </div>
</div>
```

- [ ] **Step 2: PHP lint check**

```bash
php -l wp-content/themes/tipni/template-parts/competition/access-banner.php
```

Expected: `No syntax errors detected`.

- [ ] **Step 3: Commit**

```bash
git add wp-content/themes/tipni/template-parts/competition/access-banner.php
git commit -m "feat(soutez): add access-banner template part"
```

---

## Task 4: Odstranit lock obrazovku v Cenách

**Files:**
- Modify: `wp-content/themes/tipni/template-parts/competition/prizes-tab.php`

**Acceptance criteria:** Záložka Ceny zobrazí cenovou sekci a "Další soutěže" pro každého návštěvníka — přihlášeného i nepřihlášeného, s produktem i bez. Lock obrazovka s tlačítky "Zakoupit přístup" je pryč.

- [ ] **Step 1: Současný stav — manuální baseline**

V prohlížeči odhlášený otevři `/soutez/hlavni-soutez/?tab=competitions`. Měla by se zobrazit lock obrazovka "Tato soutěž je dostupná pouze po zakoupení". Tu chceme nahradit.

- [ ] **Step 2: Přepsat `prizes-tab.php`**

Otevři `wp-content/themes/tipni/template-parts/competition/prizes-tab.php` a kompletně nahraď jeho obsah tímto (odstranění `$is_locked` logiky a celého if/else bloku):

```php
<?php
/**
 * Template part for displaying competition prizes tab
 *
 * @package TipniJinak
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

$competition_id = $args['competition_id'] ?? get_the_ID();
$active_tab = $args['active_tab'] ?? '';
?>

<!-- TAB 1: Competitions/Ceny -->
<div class="competitions <?php echo $active_tab === 'competitions' ? 'active' : ''; ?>">
    <!-- Obsah záložky Ceny -->
    <div class="main-competition">
        <div class="competition-description">
            <?php
            $prizes_group = get_field('ceny_souteze');
            if (!empty($prizes_group)) :
                $section_title = !empty($prizes_group['nadpis_sekce']) ? $prizes_group['nadpis_sekce'] : 'O co hrajeme';
                $section_description = !empty($prizes_group['popis_sekce']) ? $prizes_group['popis_sekce'] : '';
                $prizes = !empty($prizes_group['ceny']) ? $prizes_group['ceny'] : array();
            ?>
                <h2><?php echo esc_html($section_title); ?></h2>
                <?php if (!empty($section_description)) : ?>
                    <p><?php echo wp_kses_post($section_description); ?></p>
                <?php endif; ?>

                <?php if (!empty($prizes)) : ?>
                    <div class="prizes-list">
                        <?php foreach ($prizes as $prize) : ?>
                            <div class="prize-item">
                                <?php if (!empty($prize['obrazek'])) : ?>
                                    <div class="prize-image">
                                        <img src="<?php echo esc_url($prize['obrazek']['sizes']['medium'] ?? $prize['obrazek']['url']); ?>"
                                             alt="<?php echo esc_attr($prize['nazev']); ?>"
                                             class="prize-image-clickable"
                                             data-lightbox-src="<?php echo esc_url($prize['obrazek']['url']); ?>"
                                             data-lightbox-caption="<?php echo esc_attr($prize['nazev']); ?>">
                                    </div>
                                <?php endif; ?>
                                <div class="prize-content">
                                    <h3><?php echo esc_html($prize['nazev']); ?></h3>
                                    <?php if (!empty($prize['popis'])) : ?>
                                        <p><?php echo wp_kses_post($prize['popis']); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <p><?php esc_html_e('Informace o cenách v této soutěži budou upřesněny.', 'tipnijinak'); ?></p>
                <?php endif; ?>
            <?php else : ?>
                <h2><?php esc_html_e('O co hrajeme', 'tipnijinak'); ?></h2>
                <p><?php esc_html_e('Informace o cenách v této soutěži budou upřesněny.', 'tipnijinak'); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Další podobné soutěže -->
    <?php
    $related_competitions = get_posts(array(
        'post_type' => 'soutez',
        'posts_per_page' => 3,
        'post__not_in' => array($competition_id),
        'meta_query' => array(
            array(
                'key' => 'aktivni',
                'value' => '1',
                'compare' => '='
            )
        )
    ));

    if (!empty($related_competitions)) :
    ?>
    <div class="other-competitions">
        <h2><?php esc_html_e('Další soutěže', 'tipnijinak'); ?></h2>
        <div class="competitions-grid">
            <?php foreach ($related_competitions as $related) : ?>
            <div class="competition">
                <div class="img-holder">
                    <?php
                    if (has_post_thumbnail($related->ID)) {
                        echo get_the_post_thumbnail($related->ID, 'medium');
                    } else {
                        echo '<img src="' . esc_url(get_template_directory_uri() . '/assets/images/competition-placeholder.jpg') . '" alt="' . esc_attr($related->post_title) . '">';
                    }
                    ?>
                </div>
                <div class="competition-text">
                    <?php
                    $rel_terms = wp_get_post_terms($related->ID, 'typ-souteze');
                    $rel_category = !empty($rel_terms) ? $rel_terms[0]->name : '';
                    ?>
                    <div class="subtitle"><?php echo esc_html($rel_category); ?></div>
                    <h3><?php echo esc_html($related->post_title); ?></h3>
                    <div class="competition-description">
                        <?php echo wp_trim_words(get_the_excerpt($related->ID), 20); ?>
                    </div>
                    <div class="btn-holder">
                        <a href="<?php echo esc_url(get_permalink($related->ID)); ?>" class="btn btn-primary"><?php esc_html_e('Vstoupit', 'tipnijinak'); ?></a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
```

- [ ] **Step 3: PHP lint check**

```bash
php -l wp-content/themes/tipni/template-parts/competition/prizes-tab.php
```

Expected: `No syntax errors detected`.

- [ ] **Step 4: Manuální verifikace**

V prohlížeči **odhlášený** otevři `/soutez/hlavni-soutez/?tab=competitions`. Musíš vidět sekci "O co hrajeme" se seznamem cen + případně "Další soutěže". **Nesmí** se zobrazit "Tato soutěž je dostupná pouze po zakoupení".

Otevři totéž **přihlášený bez produktu** — stejný výsledek.

Otevři totéž **přihlášený s produktem** — stejný výsledek (žádná regrese).

- [ ] **Step 5: Commit**

```bash
git add wp-content/themes/tipni/template-parts/competition/prizes-tab.php
git commit -m "feat(soutez): show prizes tab to all visitors, remove paywall"
```

---

## Task 5: Záložka Tipování — view-only mode

**Files:**
- Modify: `wp-content/themes/tipni/template-parts/competition/betting-tab.php`

**Acceptance criteria:** Při `$is_view_only === true`: banner se vykreslí nad `.two-columns`, wrapper `.guessing` má třídu `competition-view-only`, ligy a zápasy se zobrazí, tlačítka 1/0/2 jsou vykreslena ale bez `data-value` (view-only), pravý sloupec obsahuje `view-only-cta` box místo recap. Submit tlačítko a recap tipů se nezobrazí. Pro přihlášeného s přístupem zůstává plné chování beze změny.

- [ ] **Step 1: Číst nové args na začátku souboru**

V `wp-content/themes/tipni/template-parts/competition/betting-tab.php` najdi blok proměnných na řádcích 12-18:

```php
$competition_id = $args['competition_id'] ?? get_the_ID();
$product_id = $args['product_id'] ?? null;
$has_access = $args['has_access'] ?? true;
$active_tab = $args['active_tab'] ?? '';
$rounds = $args['rounds'] ?? array();
$current_round = $args['current_round'] ?? null;
$body_text = $args['body_text'] ?? '30 bodů';
```

Přidej za `$body_text` tři další řádky:

```php
$is_view_only = $args['is_view_only'] ?? false;
$access_message = $args['access_message'] ?? '';
$shop_url = $args['shop_url'] ?? home_url('/obchod/');
```

- [ ] **Step 2: Nahradit lock blok view-only logikou**

Najdi otevírací `<div class="guessing ...">` (řádek 35) a celý blok od `<?php if ($product_id && !$has_access) : ?>` (řádek 36) až po jeho `<?php elseif (!empty($rounds)) : ?>` (řádek 41).

Stará verze:

```php
<div class="guessing <?php echo $active_tab === 'guessing' ? 'active' : ''; ?>">
    <?php if ($product_id && !$has_access) : ?>
    <div class="competition-locked">
        <p><?php esc_html_e('Pro přístup k tipování musíte zakoupit přístup.', 'tipnijinak'); ?></p>
        <a href="<?php echo esc_url(add_query_arg('tab', 'competitions', get_permalink())); ?>" class="btn btn-primary"><?php esc_html_e('Zobrazit detaily', 'tipnijinak'); ?></a>
    </div>
    <?php elseif (!empty($rounds)) : ?>
```

Nahraď za:

```php
<div class="guessing <?php echo $active_tab === 'guessing' ? 'active' : ''; ?> <?php echo $is_view_only ? 'competition-view-only' : ''; ?>">
    <?php if ($is_view_only) : ?>
        <?php get_template_part('template-parts/competition/access-banner', null, array(
            'access_message' => $access_message,
            'shop_url' => $shop_url,
        )); ?>
    <?php endif; ?>
    <?php if (!empty($rounds)) : ?>
```

(Změnili jsme: 1. `class` na wrapperu, 2. původní `if ($product_id && !$has_access)` blok pryč, 3. místo něj se vykreslí banner pokud `is_view_only`, 4. `elseif` se mění na samostatný `if`.)

- [ ] **Step 3: Skrýt login-required výzvu ve view-only — odds buttons**

Najdi blok `<?php elseif ($current_round['stav_kola'] === 'otevreno' || $current_round['stav_kola'] === 'probihajici') : ?>` (řádek 316) a uvnitř blok `<?php if (is_user_logged_in()) : ?>` ... `<?php else : ?>` ... `<?php endif; ?>` (řádky 317-375).

Logika: ve view-only módu **vždy** vykreslíme odds buttons (ne jen pro logged-in usery). Tlačítka budou ale bez `data-value` aby JS handler tipování je neaktivoval.

Změň podmínku `<?php if (is_user_logged_in()) : ?>` (řádek 317) na:

```php
<?php if ($is_view_only) : ?>
                            <div class="odds view-only">
                                <div class="odds-button">1</div>
                                <div class="odds-button">0</div>
                                <div class="odds-button">2</div>
                            </div>
<?php elseif (is_user_logged_in()) : ?>
```

Ostatní (existující `is_user_logged_in()` větev + `else` s login linkem) zůstávají beze změny. Výsledek:

- view-only → 3 tlačítka bez data-value (CSS udělá disabled vzhled, JS udělá scroll-to-banner)
- přihlášený s přístupem → existující funkční tipovací tlačítka
- nepřihlášený s neuzavřenou soutěží bez produktu → `is_view_only=false` (soutěž nemá produkt), zobrazí se `login-required` jako dřív

- [ ] **Step 4: View-only mód pro pravý sloupec recap**

Najdi v `betting-tab.php` blok `<div class="two-columns__column right recap">` (řádek 389) a celé jeho tělo:

Stará verze (řádky 389-482):

```php
<div class="two-columns__column right recap">
    <?php if (is_user_logged_in() && $current_round) :
        // ... celá existující logika recap, matches-recap, recap-bottom, login-to-tip ...
    <?php endif; ?>
</div>
```

Změň otevírací podmínku tak, aby ve view-only módu vykreslila CTA box. Najdi `<?php if (is_user_logged_in() && $current_round) : ` (řádek 390) a před něj přidej view-only větev. Konkrétně nahraď:

```php
<div class="two-columns__column right recap">
    <?php if (is_user_logged_in() && $current_round) :
```

Za:

```php
<div class="two-columns__column right recap">
    <?php if ($is_view_only) : ?>
    <div class="view-only-cta">
        <h3><?php esc_html_e('Získej přístup', 'tipnijinak'); ?></h3>
        <p><?php esc_html_e('Zakup libovolný produkt v eshopu a začni tipovat.', 'tipnijinak'); ?></p>
        <a href="<?php echo esc_url($shop_url); ?>" class="btn btn-primary"><?php esc_html_e('Zobrazit produkty', 'tipnijinak'); ?></a>
    </div>
    <?php elseif (is_user_logged_in() && $current_round) :
```

A poslední `<?php else : ?>` před `<div class="login-to-tip">` (řádek 476) zůstává — to je fallback pro nepřihlášené v soutěži bez produktu.

- [ ] **Step 5: PHP lint check**

```bash
php -l wp-content/themes/tipni/template-parts/competition/betting-tab.php
```

Expected: `No syntax errors detected`.

- [ ] **Step 6: Manuální verifikace — odhlášený**

V prohlížeči **odhlášený** otevři `/soutez/hlavni-soutez/?tab=guessing`. Musíš vidět:
- Banner nahoře s textem výzvy a tlačítkem "Zobrazit produkty"
- Levý sloupec: navigaci kol, ligy, zápasy, tlačítka 1/0/2 (tlumená, ale viditelná — CSS přidáme v Task 7)
- Pravý sloupec: box "Získej přístup" s tlačítkem "Zobrazit produkty" (žádný tips recap)
- Žádné "Uložit tipy" tlačítko

- [ ] **Step 7: Manuální verifikace — přihlášený s přístupem**

Přihlas se jako uživatel, který má zakoupený propojený produkt. Otevři `/soutez/hlavni-soutez/?tab=guessing`. Musíš vidět plný UX beze změny: žádný banner, funkční tipovací tlačítka, pravý sloupec s tipy a "Uložit/aktualizovat".

- [ ] **Step 8: Commit**

```bash
git add wp-content/themes/tipni/template-parts/competition/betting-tab.php
git commit -m "feat(soutez): replace betting tab paywall with view-only mode"
```

---

## Task 6: Záložka Výsledky tipování — view-only mode

**Files:**
- Modify: `wp-content/themes/tipni/template-parts/competition/results-tab.php`

**Acceptance criteria:** Při `$is_view_only === true`: banner se vykreslí nahoře, místo osobních tipů se zobrazí seznam ukončených zápasů ze všech kol (datum sestupně) se skóre. Pro přihlášeného s přístupem beze změny.

- [ ] **Step 1: Číst nové args na začátku souboru**

V `wp-content/themes/tipni/template-parts/competition/results-tab.php` najdi blok proměnných na řádcích 12-19:

```php
$competition_id = $args['competition_id'] ?? get_the_ID();
$product_id = $args['product_id'] ?? null;
$has_access = $args['has_access'] ?? true;
$active_tab = $args['active_tab'] ?? '';
$user_points = $args['user_points'] ?? 0;
$user_tips_count = $args['user_tips_count'] ?? 0;
$user_ranking = $args['user_ranking'] ?? 0;
$rounds = $args['rounds'] ?? array();
```

Přidej za:

```php
$is_view_only = $args['is_view_only'] ?? false;
$access_message = $args['access_message'] ?? '';
$shop_url = $args['shop_url'] ?? home_url('/obchod/');
```

- [ ] **Step 2: Nahradit lock blok view-only větví**

Najdi blok `<?php if ($product_id && !$has_access) : ?>` (řádek 24) a jeho ukončení `<?php elseif (is_user_logged_in()) : ?>` (řádek 29).

Stará verze:

```php
<div class="guessing-results <?php echo $active_tab === 'guessing-results' ? 'active' : ''; ?>">
    <?php if ($product_id && !$has_access) : ?>
    <div class="competition-locked">
        <p><?php esc_html_e('Pro přístup k výsledkům musíte zakoupit přístup.', 'tipnijinak'); ?></p>
        <a href="<?php echo esc_url(add_query_arg('tab', 'competitions', get_permalink())); ?>" class="btn btn-primary"><?php esc_html_e('Zobrazit detaily', 'tipnijinak'); ?></a>
    </div>
    <?php elseif (is_user_logged_in()) : ?>
```

Nahraď za:

```php
<div class="guessing-results <?php echo $active_tab === 'guessing-results' ? 'active' : ''; ?> <?php echo $is_view_only ? 'competition-view-only' : ''; ?>">
    <?php if ($is_view_only) : ?>
        <?php get_template_part('template-parts/competition/access-banner', null, array(
            'access_message' => $access_message,
            'shop_url' => $shop_url,
        )); ?>

        <?php
        // Seskládat ukončené zápasy ze všech kol, seřadit sestupně podle data
        $finished_matches = array();
        foreach ($rounds as $round) {
            if (empty($round['matches'])) {
                continue;
            }
            foreach ($round['matches'] as $match) {
                if (($match['status'] ?? '') !== 'ukonceny') {
                    continue;
                }
                $match['_round_label'] = $round['cislo_kola'] . '. kolo';
                $parts = explode('.', $match['date']);
                $sort_key = isset($parts[2], $parts[1], $parts[0])
                    ? strtotime($parts[2] . '-' . $parts[1] . '-' . $parts[0] . ' ' . $match['time'])
                    : 0;
                $match['_sort_key'] = $sort_key;
                $finished_matches[] = $match;
            }
        }
        usort($finished_matches, function ($a, $b) {
            return $b['_sort_key'] - $a['_sort_key'];
        });
        ?>

        <?php if (!empty($finished_matches)) : ?>
        <div class="results-public-list">
            <h3><?php esc_html_e('Výsledky ukončených zápasů', 'tipnijinak'); ?></h3>
            <?php foreach ($finished_matches as $match) : ?>
            <div class="match">
                <div class="match-time">
                    <span class="match-time__hours"><?php echo esc_html($match['time']); ?></span>
                    <span class="match-time__date"><?php echo esc_html($match['date']); ?></span>
                </div>
                <div class="match-info">
                    <div class="home team">
                        <div class="team-name" title="<?php echo esc_attr($match['teams']['home']['name']); ?>"><?php echo esc_html($match['teams']['home']['abbreviation']); ?></div>
                        <div class="logo-holder">
                            <?php if (!empty($match['teams']['home']['logo'])) : ?>
                                <img src="<?php echo esc_url($match['teams']['home']['logo']); ?>" alt="<?php echo esc_attr($match['teams']['home']['name']); ?>">
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="match-score"><?php echo esc_html($match['score']); ?></div>
                    <div class="away team">
                        <div class="team-name" title="<?php echo esc_attr($match['teams']['away']['name']); ?>"><?php echo esc_html($match['teams']['away']['abbreviation']); ?></div>
                        <div class="logo-holder">
                            <?php if (!empty($match['teams']['away']['logo'])) : ?>
                                <img src="<?php echo esc_url($match['teams']['away']['logo']); ?>" alt="<?php echo esc_attr($match['teams']['away']['name']); ?>">
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="match-round-label"><?php echo esc_html($match['_round_label']); ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else : ?>
        <div class="no-completed-matches">
            <p><?php esc_html_e('Zatím nejsou ukončené žádné zápasy.', 'tipnijinak'); ?></p>
        </div>
        <?php endif; ?>
    <?php elseif (is_user_logged_in()) : ?>
```

(Změnili jsme: 1. třída wrapperu, 2. původní paywall blok nahrazen view-only logikou s bannerem a seznamem ukončených zápasů, 3. `elseif (is_user_logged_in())` zůstává.)

- [ ] **Step 3: PHP lint check**

```bash
php -l wp-content/themes/tipni/template-parts/competition/results-tab.php
```

Expected: `No syntax errors detected`.

- [ ] **Step 4: Manuální verifikace — odhlášený**

V prohlížeči **odhlášený** otevři `/soutez/hlavni-soutez/?tab=guessing-results`. Musíš vidět:
- Banner nahoře
- Sekci "Výsledky ukončených zápasů" se seznamem (pokud existují) — pro každý zápas datum/čas, týmy, skóre, label kola
- Žádné "Pro zobrazení výsledků se musíte přihlásit"
- Žádné "Pro přístup k výsledkům musíte zakoupit"

Pokud žádné zápasy se stavem `ukonceny` neexistují, zobrazí se "Zatím nejsou ukončené žádné zápasy."

- [ ] **Step 5: Manuální verifikace — přihlášený s přístupem**

Přihlas se s userem, který má produkt. Otevři `/soutez/hlavni-soutez/?tab=guessing-results`. Musíš vidět plný UX (statistiky, body, tipy podle kol) beze změny.

- [ ] **Step 6: Commit**

```bash
git add wp-content/themes/tipni/template-parts/competition/results-tab.php
git commit -m "feat(soutez): replace results tab paywall with public match results"
```

---

## Task 7: CSS styly pro view-only mode

**Files:**
- Modify: `wp-content/themes/tipni/assets/css/single-competition.css` (append at end)

**Acceptance criteria:** Banner se vizuálně odlišuje (barvy themu), odds tlačítka ve view-only módu jsou tlumená a click-pointer, CTA box vypadá jako card, výsledky veřejné jsou čitelné.

- [ ] **Step 1: Připojit styly na konec souboru**

Otevři `wp-content/themes/tipni/assets/css/single-competition.css` a přidej na úplný konec (za poslední `}` na řádku ~1099):

```css

/* === View-only competition mode === */

.access-banner {
    background: linear-gradient(135deg, #1f1e29 0%, #2a2937 100%);
    border-left: 4px solid #ffb800;
    border-radius: 8px;
    padding: 20px 24px;
    margin-bottom: 24px;
    color: #fff;
}

.access-banner__content {
    display: flex;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}

.access-banner__text {
    margin: 0;
    flex: 1;
    min-width: 240px;
    font-size: 16px;
    font-weight: 500;
    line-height: 1.4;
    color: #fff;
}

.access-banner__cta {
    white-space: nowrap;
    flex-shrink: 0;
}

/* View-only stav tipovacích tlačítek */
.competition-view-only .odds.view-only .odds-button {
    cursor: pointer;
    opacity: 0.5;
    transition: opacity 0.2s ease;
}

.competition-view-only .odds.view-only .odds-button:hover {
    opacity: 0.85;
}

/* CTA box místo recap sloupce */
.view-only-cta {
    padding: 30px 24px;
    background: #16151e;
    border: 1px solid #2a2937;
    border-radius: 8px;
    text-align: center;
    color: #fff;
}

.view-only-cta h3 {
    margin: 0 0 12px;
    color: #fff;
}

.view-only-cta p {
    margin: 0 0 20px;
    color: #b8b8c8;
    line-height: 1.4;
}

/* Veřejný seznam výsledků (Výsledky tab view-only) */
.results-public-list {
    margin-top: 20px;
}

.results-public-list h3 {
    margin: 0 0 16px;
}

.results-public-list .match {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 14px 16px;
    background: #16151e;
    border-radius: 8px;
    margin-bottom: 10px;
}

.results-public-list .match-time {
    display: flex;
    flex-direction: column;
    min-width: 64px;
    font-size: 13px;
    color: #b8b8c8;
}

.results-public-list .match-info {
    flex: 1;
    display: flex;
    align-items: center;
    gap: 12px;
    justify-content: center;
}

.results-public-list .match-info .team {
    display: flex;
    align-items: center;
    gap: 8px;
}

.results-public-list .match-info .team .logo-holder img {
    width: 28px;
    height: 28px;
    object-fit: contain;
}

.results-public-list .match-info .match-score {
    font-weight: 700;
    min-width: 60px;
    text-align: center;
}

.results-public-list .match-round-label {
    font-size: 12px;
    color: #888;
    min-width: 70px;
    text-align: right;
}

@media (max-width: 600px) {
    .access-banner__content {
        flex-direction: column;
        align-items: stretch;
    }
    .access-banner__cta {
        text-align: center;
    }
    .results-public-list .match {
        flex-wrap: wrap;
    }
    .results-public-list .match-round-label {
        width: 100%;
        text-align: left;
    }
}
```

- [ ] **Step 2: Manuální verifikace**

Otevři odhlášený `/soutez/hlavni-soutez/?tab=guessing` (hard refresh `Cmd+Shift+R` aby se nový CSS načetl). Musíš vidět:
- Banner: tmavé pozadí s žlutým border-left, bílý text, primary tlačítko vpravo
- Odds tlačítka 1/0/2: tlumená (opacity ~0.5), při hoveru se zvýrazní
- Pravý sloupec: card s "Získej přístup", popisem a CTA tlačítkem

Otevři `?tab=guessing-results` — banner + seznam ukončených zápasů s teamy/skóre/labelem kola.

Otevři mobile viewport (DevTools < 600px) — banner se zalomí pod sebe.

- [ ] **Step 3: Commit**

```bash
git add wp-content/themes/tipni/assets/css/single-competition.css
git commit -m "feat(soutez): style view-only mode banner, CTA and public results"
```

---

## Task 8: JS scroll handler

**Files:**
- Modify: `wp-content/themes/tipni/assets/js/single-soutez.js`

**Acceptance criteria:** Když je na stránce wrapper `.competition-view-only` a uživatel klikne na `.odds-button` uvnitř něj, stránka smooth-scrolluje na `#access-banner`. Click na `.submit-tips` (kdyby nedopatřením zůstal) má stejné chování. Žádný jQuery, vanilla JS.

- [ ] **Step 1: Najít konec hlavního `DOMContentLoaded` listeneru**

V `wp-content/themes/tipni/assets/js/single-soutez.js` najdi konec souboru. Soubor je obalen v `document.addEventListener('DOMContentLoaded', function() { ... });`. Najdi poslední `}` před uzavřením tohoto listeneru a před něj přidej nový blok kódu.

Konkrétně, hledej blok `closeLightbox()` funkce (cca řádek 720). Hned **za uzavírací `}` funkce `closeLightbox`** a **před** uzavírací `});` celého `DOMContentLoaded` listeneru přidej:

```javascript

    // === View-only mode: scroll to access banner on disabled tip click ===
    (function initViewOnlyScroll() {
        const wrapper = document.querySelector('.competition-view-only');
        if (!wrapper) return;
        const banner = document.getElementById('access-banner');
        if (!banner) return;

        wrapper.addEventListener('click', function (e) {
            const target = e.target.closest('.odds-button, .submit-tips');
            if (!target) return;
            e.preventDefault();
            e.stopPropagation();
            banner.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    })();
```

Pokud si nejsi jistý, kde přesně je konec `DOMContentLoaded` listeneru, ověř to:

```bash
tail -3 wp-content/themes/tipni/assets/js/single-soutez.js
```

Měl bys vidět něco jako:

```
        lightboxImage.src = '';
        lightboxCaption.textContent = '';
    }
}
```

Poslední `}` zavírá funkci `closeLightbox`. Pak by mělo následovat `});` zavírající `DOMContentLoaded`. Pokud chybí, soubor končí mírně rozbitě — kód se připojuje **před** tento finální `});`. Pokud `});` neexistuje, pridej blok na konec souboru a obal ho do vlastního `DOMContentLoaded`:

```javascript
document.addEventListener('DOMContentLoaded', function () {
    const wrapper = document.querySelector('.competition-view-only');
    if (!wrapper) return;
    const banner = document.getElementById('access-banner');
    if (!banner) return;

    wrapper.addEventListener('click', function (e) {
        const target = e.target.closest('.odds-button, .submit-tips');
        if (!target) return;
        e.preventDefault();
        e.stopPropagation();
        banner.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
});
```

- [ ] **Step 2: Ověřit syntax**

V prohlížeči otevři `/soutez/hlavni-soutez/?tab=guessing` jako odhlášený, otevři DevTools Console. **Žádné JS chyby**. Pokud jsou, oprav syntax.

- [ ] **Step 3: Manuální verifikace**

V prohlížeči odhlášený na `/soutez/hlavni-soutez/?tab=guessing`. Najdi nějaký zápas s tlačítky 1/0/2. **Scrolluj dolů** tak, aby banner nebyl vidět. Klikni na "0" (nebo jakékoli) tlačítko. Stránka by měla smooth-scrollnout nahoru na banner.

Otestuj i opačný scénář: přihlas se s uživatelem **s přístupem**. Klik na 1/0/2 by měl normálně tipovat (žádný scroll), protože `.competition-view-only` na wrapperu chybí.

- [ ] **Step 4: Commit**

```bash
git add wp-content/themes/tipni/assets/js/single-soutez.js
git commit -m "feat(soutez): scroll to access banner on view-only odds click"
```

---

## Task 9: End-to-end manuální verifikace

**Files:** žádné změny.

**Acceptance criteria:** Všech 8 scénářů z testovací matice ze specu funguje. Žádné regrese pro přihlášené s přístupem.

- [ ] **Step 1: Scénář 1 — odhlášený / hlavní soutěž**

Otevři `/soutez/hlavni-soutez/`. Bez přihlášení projdi všechny 4 záložky:
- Ceny: vidí "O co hrajeme" a "Další soutěže". Žádný lock.
- Tipování: banner + view-only odds + CTA v pravém sloupci. Klik na 1/0/2 → smooth scroll na banner.
- Výsledky tipování: banner + seznam ukončených zápasů.
- Žebříček: standardní tabulka.

- [ ] **Step 2: Scénář 2 — odhlášený / klubová soutěž**

Otevři `/soutez/soutez-pro-klub/`. Projdi všechny 4 záložky. Chování identické se scénářem 1.

- [ ] **Step 3: Scénář 3 — přihlášený bez produktu**

Vytvoř nebo použij účet, který nemá zakoupený žádný z propojených produktů. Otevři `/soutez/hlavni-soutez/`. Projdi všechny 4 záložky. Chování identické se scénářem 1 (banner, view-only, scroll).

- [ ] **Step 4: Scénář 4 — přihlášený s produktem (REGRESSION)**

Přihlas se s účtem, který má zakoupený alespoň jeden propojený produkt. Otevři `/soutez/hlavni-soutez/`:
- Ceny: jako dřív.
- Tipování: žádný banner. Funkční tipovací tlačítka — klik změní tip, "Uložit/aktualizovat" funguje.
- Výsledky tipování: žádný banner. Statistiky, body, tipy podle kol — jako dřív.
- Žebříček: jako dřív.

**Žádné regrese** v plné funkčnosti.

- [ ] **Step 5: Scénář 5 — ACF override textu výzvy**

V admin → Soutěže → Hlavní soutěž → field "Text výzvy k zakoupení" zadej vlastní text, např.:

```
Tip dne: koupí ŘÁDNÉHO produktu se odemkne tipování v obou soutěžích!
```

Ulož. Pak otevři odhlášený `/soutez/hlavni-soutez/?tab=guessing`. Banner by měl zobrazit klientův text.

Otevři `/soutez/soutez-pro-klub/?tab=guessing` — banner zobrazí **default text** (klubová má pole prázdné).

Po testu pole opět vyprázdni (nebo nech).

- [ ] **Step 6: Scénář 6 — soutěž bez propojeného produktu**

Vytvoř testovací soutěž bez propojeného `woocommerce_produkt` (nebo použij existující, pokud existuje). Otevři ji odhlášený. Žádný banner se nezobrazí (`is_view_only = false`). V Tipování: pokud je kolo otevřené, nepřihlášený uvidí `login-required` link jako dřív (regresivní chování beze změny).

- [ ] **Step 7: Scénář 7 — CTA destination**

V banneru i v CTA boxu klikni "Zobrazit produkty". Musí otevřít WooCommerce shop stránku (typicky `/obchod/`).

- [ ] **Step 8: Scénář 8 — přímý URL na tab**

Otevři odhlášený `/soutez/hlavni-soutez/?tab=guessing` přímým URL (ne přes proklik z navigace). Musí se zobrazit view-only tipování s bannerem, ne lock obrazovka.

- [ ] **Step 9: Final commit (žádné code changes, jen verifikační záznam)**

Pokud jsi během verifikace musel cokoli upravit, commitni opravy. Jinak žádný commit netřeba — všechno je commitnuté z předchozích tasků.

```bash
git status   # mělo by být "clean"
git log --oneline -8
```

Měl bys vidět 8 commitů od Task 1 po Task 8.

---

## Self-Review Checklist (po dokončení implementace)

- [ ] Spec coverage: každý bod z [specu](../specs/2026-05-22-view-only-competition-design.md) má odpovídající task v plánu (ACF pole → Task 1, helpers + data → Task 2, banner partial → Task 3, prizes → Task 4, betting → Task 5, results → Task 6, CSS → Task 7, JS → Task 8, E2E → Task 9).
- [ ] Žádné placeholdery (TBD, "implement later"). Každý task má konkrétní code snippets a souborové cesty.
- [ ] Type consistency: `is_view_only`, `access_message`, `shop_url` mají stejné jméno všude v plánu.
- [ ] Commit per task (8 commitů + případné fix-up commity).
- [ ] AJAX endpoint `tipnijinak_save_tips` ([functions.php:1348](../../wp-content/themes/tipni/functions.php#L1348)) má server-side `tipnijinak_user_has_access_to_competition` check — žádný klient nemůže obejít view-only mód. **Není potřeba měnit.**
