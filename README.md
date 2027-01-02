# Bombora Manager

Správa všech pluginů Bombora group s.r.o. na jednom místě (podobně jako WPify).

| Modul | Složka pluginu | Repozitář |
|---|---|---|
| Bombora Manager | `bombora-manager` | `bombora-tech/bombora-manager` |
| Pop-up košík | `bombora-cart-popup` | `bombora-tech/bombora-cart-popup` |
| Smart Search | `zg-smart-search` | `bombora-tech/bombora-smart-search` |
| Wine Nutrition | `wine-nutrition-manager` | `bombora-tech/bombora-wine-nutrition` |
| Mergado WPML | `bombora-mergado-wpml` | `bombora-tech/mergado-wpml-support` |
| B2B Agent | `bombora-b2b-agent` (dříve `zg-b2b`) | `bombora-tech/bombora-b2b-agent` |
| PayPal via Stripe | `bombora-stripe-paypal` | `bombora-tech/stripe-paypal-support` |
| Ceník PDF | `bombora-pricelist-export` | `bombora-tech/pricelist-export` |
| Stavy objednávek | `bombora-order-statuses` | `bombora-tech/stavy-objednavek-woo-nestandard` |
| SecOps | `bombora-secops` | `bombora-tech/bombora-secops` |
| Phone Control | `bombora-phone-control` | `bombora-tech/phone-control` |

## Varianty balení (Bricks)
- Bricks → Query loop → typ **Bombora: Varianty balení**. Zdroj: Up-selly produktu, jinak automaticky bundly téhož produktu (3×, 6× …).
- Tagy: `{bombora_bundle_saving}`, `{bombora_bundle_saving_pct}`, `{bombora_bundle_qty}`, `{bombora_bundle_unit_price}`, `{bombora_bundle_variants_count}`.
- Vypnutí automatiky: filtr `bombora_bundle_variants_auto` → `false`.

## DPH dopravy a balného podle zboží
- Doprava a balné / poplatek za malou objednávku mají nejvyšší sazbu z placeného zboží v košíku. Sazby se berou z tabulek WooCommerce podle země zákazníka.
- Podmínka: WooCommerce → Nastavení → Daň → *Třída daně dopravy* = podle položek košíku.
- Cena s DPH zůstává stejná. U způsobů dopravy s cenou zadanou bez DPH (`ppl_parcelshop`, `local_pickup`, `flat_rate`) ji drží modul, seznam upraví filtr `bombora_ancillary_tax_net_methods`.
- Balné se pozná podle začátku názvu: Balné, Verpackung…, Packaging…, Упаковка…, Small order fee. Jiný název: filtr `bombora_ancillary_tax_fee_pattern`.
- Vypnutí: filtr `bombora_ancillary_tax` → `false`.

## Dýško v procentech z ceny s DPH

- WPC Order Tip počítá procenta z ceny bez DPH. Modul mu jako základ dá cenu zboží s DPH (449 Kč, 10 % = 44,90 Kč), bez dopravy a poplatků.
- Aby vyšlo přesně 44,90 Kč, musí být v pluginu *Round tip amount* = *No*. Sazbu DPH dýška určuje tamtéž *Tax class*.
- Vypnutí: filtr `bombora_tip_from_gross` → `false`.

## Jak to funguje
- V seznamu **Pluginy** je vidět jen Bombora Manager; moduly jsou skryté a spravují se v *Bombora → Moduly* (aktivace, deaktivace, smazání, aktualizace). Pod řádkem Manageru je přehled modulů. Vypnutí: `define( 'BOMBORA_SHOW_MODULE_PLUGINS', true );` ve wp-config. Po deaktivaci Manageru se moduly v seznamu znovu objeví.
- **Bombora → Moduly**: instalace, aktivace, nastavení a aktualizace modulů.
- Aktualizace se objeví i v běžném *Nástěnka → Aktualizace* (kontrola každých 6 h, ručně tlačítkem „Zkontrolovat aktualizace“).
- Na webech se nic nekonfiguruje – repozitáře jsou veřejné, zdroje jsou pevně v kódu.

## Aktualizace z Cockpitu
- `wc-bombora/v1/updates`: GET vrátí dostupné aktualizace pluginů a šablon, POST (`type`, `item`, `version`) aktualizuje jednu položku. POST s `type=translations` stáhne čekající překlady.
- Klíč REST API WooCommerce musí patřit správci webu, pro POST s oprávněním zápisu. Respektuje `DISALLOW_FILE_MODS`.
- Když úvodní stránka, obchod nebo administrace po aktualizaci vrací HTTP 5xx, vrátí se soubory předchozí verze.

## Eurofaktura pro Cockpit
- `wc-bombora/v1/eurofaktura`: GET vrátí čas posledního přístupu Eurofaktury (stačí čtení). POST (`order_id`, `topic` = `order.updated` nebo `order.created`) jednou doručí webhook Eurofaktury pro danou objednávku, klíč musí mít oprávnění zápisu.
- Odpověď `{"ok":true,"http":200}` znamená, že Eurofaktura webhook přijala, ne že objednávku naimportovala. Chyby `bombora_ef_*` = nic se neodeslalo.

## Překlady článků z Cockpitu (WPML)
- `wc-bombora/v1/translations`: GET (`id`) vrátí `{"id":123,"lang":"cs","translations":{"cs":123,"en":456}}`, POST (`original`, `translation`, `lang`) nastaví článek jako překlad a vrátí stejný tvar.
- Jen články (typ `post`), i koncepty. Přihlášení heslem aplikace, uživatel musí mít právo oba články upravit.
- Bez WPML vrací 501. Když originál překlad v tom jazyce už má, překlad už patří k jiným článkům nebo jazyk není aktivní, vrací 409. Opakování stejného požadavku projde.

## Popis kategorie z Cockpitu
- `wc-bombora/v1/category-description`: GET (`id`) vrátí `{"id":12,"description":"…"}`, POST (`id`, `description`, `expected`) uloží nový popis i s nadpisy, seznamy a tabulkami a vrátí stejný tvar.
- `expected` = popis, který byl na webu před změnou. Když nesouhlasí, vrací 409 a nic neuloží. Značky, které WordPress nepovoluje v obsahu článku, vrací 400.
- Uživatel musí mít právo upravovat kategorie produktů (Správce obchodu).

## Vydání nové verze (libovolného modulu)
1. Zvýšit verzi v hlavičce pluginu (a v konstantě verze).
2. Doplnit `CHANGELOG.md`.
3. Push do `main` → GitHub Action sama vytvoří Release `vX.Y.Z` s `<slozka>.zip` + `.sha256` (jen pokud ta verze ještě nebyla vydána).

Release musí obsahovat asset pojmenovaný přesně podle tabulky (`<slozka>.zip` a `<slozka>.zip.sha256`) a ZIP musí obsahovat jedinou složku pluginu – jinak ho Manager odmítne.

## Přidání nového modulu
Doplnit položku do `includes/class-catalog.php` (název, soubor, repo, asset, stránka nastavení) a vydat novou verzi Manageru.

## Bezpečnost
- Zdroje instalace pevně v kódu (žádné URL z administrace/DB).
- HTTPS + povolení hostitelé GitHubu; přesměrování na CDN bez autorizační hlavičky.
- SHA-256 (`hash_equals`) + kontrola struktury ZIPu před instalací; limit 20 MB.
- `install_plugins` / `update_plugins` / `activate_plugins` + nonce; respektuje `DISALLOW_FILE_MODS`.
- Volitelně `BOMBORA_GITHUB_TOKEN` (wp-config) – jen pro privátní repa nebo vyšší limit API.
