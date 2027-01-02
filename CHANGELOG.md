# Changelog

## [1.17.0] - 2027-01-02

### Přidáno
- Modul **Bombora Phone Control** (repo `phone-control`, složka `bombora-phone-control`): telefon v pokladně s vlajkou a předvolbou podle země, kontrola čísla na serveru a jednotný tvar v objednávce. Náhrada za Toret Phone. Zapíná a vypíná se v *Bombora → Moduly*.

## [1.16.0] - 2027-01-02

### Přidáno
- Uložení popisu kategorie produktů s nadpisy, seznamy a tabulkami pro SEO specialistu v Bombora Cockpitu. Koncový bod `wc-bombora/v1/category-description` mění jen popis, nepovolené značky (skripty, formuláře) odmítne a popis, který mezitím někdo upravil, nepřepíše.

## [1.15.0] - 2026-12-29

### Přidáno
- Opětovné odeslání jedné objednávky do Eurofaktury pro Bombora Cockpit (*Monitoring*). POST na `wc-bombora/v1/eurofaktura` s klíčem REST API s oprávněním zápisu jednou doručí stávající webhook WooCommerce. Objednávku ani webhook nemění, zákazníkovi nic neposílá. Zrušené a nezaplacené objednávky odmítne, stejnou objednávku pustí nejvýš jednou za 10 minut a neodesílá, když webhook opakovaně selhává.

## [1.14.0] - 2026-12-28

### Přidáno
- Propojení překladů článků na dálku pro SEO specialistu v Bombora Cockpitu (weby s WPML). Koncový bod `wc-bombora/v1/translations` vrátí jazyk článku a jeho překlady a umí nastavit jeden článek jako překlad druhého. Existující propojení nemění a nic nemaže.

## [1.13.0] - 2026-12-25

### Změněno
- **Dýško v procentech se počítá z ceny zboží s DPH** (WPC Order Tip). Košík za 449 Kč a 10 % dá 44,90 Kč místo 37,11 Kč. Základ je zboží bez dopravy a poplatků, před slevovými kupóny. Pevné částky se nemění. Vypnutí: filtr `bombora_tip_from_gross` → `false`.

## [1.12.1] - 2026-12-24

### Změněno
- Položka **Bombora** je v levém menu administrace hned nad WooCommerce.

## [1.12.0] - 2026-12-23

### Přidáno
- Překlady na dálku pro Bombora Cockpit (*Monitoring*): `wc-bombora/v1/updates` vrací počet čekajících překladů a s `type=translations` je stáhne z wordpress.org (pluginy, šablony i WordPress). Placené pluginy mívají překlady přímo v sobě.

## [1.11.0] - 2026-12-23

### Přidáno
- Aktualizace pluginů a šablon na dálku pro Bombora Cockpit (*Monitoring*). Koncový bod `wc-bombora/v1/updates` vrátí, co je na webu k aktualizaci, a s klíčem REST API s oprávněním zápisu aktualizuje jednu vybranou položku. Umí jen nainstalované pluginy a šablony, na které WordPress sám nabízí novou verzi. Nic neinstaluje, nezapíná, nevypíná ani nemaže.
- Pojistka: když web po aktualizaci přestane fungovat (HTTP 5xx), vrátí se soubory předchozí verze. Databáze se nevrací.

## [1.10.0] - 2026-12-23

### Přidáno
- Čas posledního přístupu Eurofaktury do e-shopu pro Bombora Cockpit (*Monitoring*). Koncový bod `wc-bombora/v1/eurofaktura` jen čte, stačí mu klíč REST API s oprávněním ke čtení a vrací název klíče, oprávnění a čas. Samotný klíč nevrací. Eurofaktura musí mít v názvu klíče slovo „Eurofaktura“.

## [1.9.1] - 2026-12-23

### Opraveno
- Cena dopravy s DPH se už nezvýší, když WooCommerce přepočítá stejné sazby dopravy víckrát za sebou (allesgeorgische.de: DHL Paketshop u potravin 7,68 místo 6,90 EUR). Přepočet vždy vychází z původní ceny.

## [1.9.0] - 2026-12-23

### Přidáno
- **DPH dopravy a balného podle zboží.** Rozhoduje nejvyšší sazba placeného zboží v košíku: stačí jeden produkt se základní sazbou a doprava i balné ji mají také. Košík jen se sníženou sazbou má i dopravu a balné se sníženou. Platí na všech e-shopech, ve všech jazycích a pro všechny země podle tabulek sazeb ve WooCommerce.
- Stejné pravidlo při přepočtu objednávky v administraci.

### Opraveno
- Smíšené košíky (např. víno + koření) měly dopravu někdy se sníženou sazbou, protože WooCommerce vybírá podle pořadí daňových tříd, ne podle výše sazby.
- PPL výdejní místa a osobní odběr stály se sníženou sazbou méně (91,64 místo 99 Kč). Cena s DPH teď zůstává stejná.

### Poznámky
- Dýška, dobírka, clo na alkohol a slevy zůstávají beze změny. Vypnutí: filtr `bombora_ancillary_tax` → `false`.

## [1.8.0] - 2026-12-22

### Přidáno
- Uložení trvalých odkazů na dálku pro tlačítko v Bombora Cockpitu (*Monitoring*). Koncový bod `wc-bombora/v1/permalinks` přijímá jen klíč REST API WooCommerce s oprávněním zápisu a umí jen znovu vytvořit pravidla odkazů. Strukturu odkazů ani `.htaccess` nemění a při podezřelém úbytku pravidel vrátí původní.

## [1.7.0] - 2026-12-22

### Přidáno
- Číslování objednávek: pole **Platí od** (datum a čas). V daný čas se číslování samo zapne, nebo se běžící řada sama přepne na nový formát – bez cronu a bez zásahu. Do té doby se nic nemění. Stav „Naplánováno od …“ / „Aktivní, nový formát od …“ je vidět v nastavení i na kartě modulu.

## [1.6.0] - 2026-12-22

### Změněno
- Číslování objednávek je **jediné místo, kde číslo vzniká**. Stejné číslo mají e-maily, WMS, Eurofaktura, dopravci i platební brány. Flash Services (od 1.8.0) k němu už nepřidává prefix a B2B Agent (od 1.37.0) „VO-“.
- Výchozí formát je číslice e-shopu podle domény + rok + 5 číslic, např. 12648207 (doplněno zgruzji.pl = 6, dallageorgia.it = 7 a geogastro.eu = 9). Dříve byla výchozí všude 9. Uložené formáty se nemění. Když formát číslici e-shopu neobsahuje, nastavení na to upozorní.
- Když se jiný plugin zeptá na číslo dřív, než bylo přiděleno, přidělí se hned.

### Přidáno
- Volba **Skrýt pořadí** (u nového nastavení zapnutá): místo pořadí náhodně vypadající číslo, ze kterého nejde poznat počet objednávek. Každé číslo vznikne právě jednou. Dřív zapnuté řady se nemění.
- Sledování objednávky zákazníkem (`[woocommerce_order_tracking]`) podle nového čísla.
- `Order_Numbers::own_number( $order )` a `Order_Numbers::find_order_id( $number )` pro ostatní pluginy.

### Opraveno
- Souběžné požadavky (návrat z platební brány + webhook) nepřidělí jedné objednávce dvě čísla.
- Kopie objednávky nepřevezme číslo originálu.
- Číslo objednávky v koši ani ID starší objednávky se nepoužije znovu.
- Po vypnutí a opětovném zapnutí modulu si objednávky z mezidobí nechají své ID.

## [1.5.4] - 2026-12-19

### Přidáno
- Modul **Bombora SecOps** (repo `bombora-secops`, složka `bombora-secops`): skrytí seznamu uživatelů v REST API, blokace výčtu autorů, omezení pokusů o přihlášení, vypnutý editor souborů, skrytí verzí WordPressu a WPML, vypnuté XML-RPC, bezpečnostní hlavičky a blokace výchozích souborů v .htaccess. Nastavení v *Bombora → SecOps*.

## [1.5.3] - 2026-12-18

### Přidáno
- Modul **Email BG Style** (repo `bombora-email-bg-style`, složka `bombora-email-bg-style`): jednotný design e-mailů WooCommerce a WPLoyalty v CS/EN/RU, náhled a testovací odeslání v *WooCommerce → Náhled e-mailů*. Nahrazuje Email Template Customizer; e-maily vlastních stavů dál odesílá Bombora Order Statuses.
- Převod ze staré složky `zgruzie-emails` (plugin „zGruzie e-maily“) přes *Bombora → Moduly → Převést*.

## [1.5.2] - 2026-12-17

### Změněno
- Bombora Order Statuses: odkaz „Nastavení“ vede na novou stránku *WooCommerce → Stavy objednávek* (přehled stavů a přidávání vlastních).

## [1.5.1] - 2026-12-17

### Přidáno
- Modul **Bombora Order Statuses** (repo `stavy-objednavek-woo-nestandard`, složka `bombora-order-statuses`): nestandardní stavy objednávek Zabaleno, Na cestě, K vyzvednutí a Vráceno na sklad (stejné slugy jako dřívější snippety), automatické e-maily zákazníkům a podpora Email Template Customizer. Nastavení e-mailů v *WooCommerce → Nastavení → E-maily*.

## [1.5.0] - 2026-12-17

### Změněno
- **Moduly jsou „uvnitř“ Manageru:** v seznamu *Pluginy* se zobrazuje jen **Bombora Manager**. Moduly z katalogu (Cart Popup, Smart Search, Wine Nutrition, Read More Toggle, Infinite Scroll, Mergado WPML, B2B Agent, PayPal via Stripe, Pricelist Export – nová i stará složka) jsou ze seznamu skryté a spravují se jen v *Bombora → Moduly*.
- Pod řádkem Manageru v seznamu *Pluginy* je přehled nainstalovaných modulů s verzí a stavem a odkaz na čekající aktualizace modulů.
- Karta modulu: aktivace / deaktivace přímo v Manageru (návrat zpět na *Bombora → Moduly*, ne do seznamu Pluginy) a nové tlačítko **Smazat** pro neaktivní modul (s potvrzením).

### Poznámky
- Moduly dál zůstávají samostatnými pluginy s vlastním repozitářem a releasem – aktualizace beze změny (*Bombora → Moduly* i *Nástěnka → Aktualizace*).
- Po deaktivaci Manageru se moduly v seznamu *Pluginy* znovu objeví (a dál běží).
- Vypnutí skrývání: `define( 'BOMBORA_SHOW_MODULE_PLUGINS', true );` ve `wp-config.php`.

## [1.4.3] - 2026-12-07

### Přidáno
- Modul **Bombora Pricelist Export** (repo `pricelist-export`, složka `bombora-pricelist-export`): export produktů do PDF – velkoobchodní ceník (tabulka) a katalog s fotkami (Mřížka / Řádky / Prezentace), CZ/EN, CZK/EUR, jen skladem / vše, logo a kontakty firmy. Nastavení v *Bombora → Ceník PDF*.

## [1.4.2] - 2026-11-28

### Přidáno
- Modul **Bombora PayPal via Stripe** (repo `stripe-paypal-support`, složka `bombora-stripe-paypal`): PayPal v pokladně zpracovaný přes Stripe, automatický webhook, refundace ze Stripe se zapisují do objednávek, spor → „Čeká na vyřízení“. Nastavení v *WooCommerce → Platby → PayPal (via Stripe)*.

## [1.4.1] - 2026-11-27

### Opraveno
- Číslování objednávek: doplněny chybějící české překlady stránky nastavení.

## [1.4.0] - 2026-11-27

### Přidáno
- Vestavěný modul **Číslování objednávek** (*Bombora → Číslování objednávek*, karta i na stránce Moduly; výchozí vypnuto):
  - Formát se zástupnými znaky `{RR}` / `{RRRR}` (rok) a `{N}` (pořadí, počet číslic nastavitelný), doporučeno `{RR}` + číslice e-shopu + `{N}` (např. VO `{RR}9{N}` → 26900001).
  - Číslo se přidělí jednou při vytvoření objednávky (klasická i bloková pokladna, admin, REST, objednávky vytvořené pluginy); koncepty číslo nespotřebují. Pořadí se zvyšuje atomicky v databázi (bez duplicit při souběžných objednávkách), existující číslo se přeskočí.
  - Objednávky vytvořené před zapnutím si nechají své číslo (ID), i když se později upraví. Po vypnutí se zobrazuje opět ID, přidělená čísla zůstávají.
  - Volitelně pořadí každý rok od 1, ruční nastavení dalšího pořadového čísla, náhled příštího čísla.
  - Upozornění: nečíselný formát nebo víc než 10 číslic (nepoužitelné jako variabilní symbol), možný překryv se staršími ID, jiný aktivní plugin pro číslování.
  - Hledání objednávek v administraci podle nového čísla (HPOS i starší úložiště).

## [1.3.1] - 2026-11-25

### Přidáno
- Modul **Bombora B2B Agent** (repo `bombora-b2b-agent`, složka `bombora-b2b-agent`): velkoobchod vo.zgruzie.cz – ceny pro schválené partnery, registrace ARES/VIES, doručení lihovin a piva jen v ČR, platba na fakturu (proforma z Eurofaktury), více doručovacích adres (pobočky). Nastavení v *WooCommerce → Bombora B2B*.
- Převod do nové složky: `zg-b2b` → `bombora-b2b-agent` (data, nastavení a B2B účty zůstanou).

## [1.3.0] - 2026-11-25

### Přidáno
- Modul **Bombora Mergado WPML** (repo `mergado-wpml-support`, složka `bombora-mergado-wpml`): samostatný Mergado produktový feed pro každý jazyk WPML, nastavení v *Bombora → Mergado feedy*.

## [1.2.1] - 2026-11-25

### Opraveno
- Varianty balení: tagy `{bombora_bundle_*}` uvnitř smyčky (včetně podmínek zobrazení) vždy čtou položku smyčky – prázdný štítek „Ušetríte“ u jednotlivého kusu se už nezobrazí.
- `{bombora_bundle_variants_count}` vrací při 0 prázdný řetězec – podmínka sekce „není prázdné“ (hodnotu „0“ Bricks v podmínkách ignoruje).

## [1.2.0] - 2026-11-25

### Přidáno
- **Varianty balení pro Bricks** (součást Manageru, bez ACF a bez snippetů):
  - Query loop typ **„Bombora: Varianty balení“** – zdroj jsou nativní WooCommerce **Up-selly** produktu; když jsou prázdné, automaticky se najde rodina balení (jednotlivý kus + WPC bundly obsahující jen tento produkt). Řazení: 1 ks → 3× → 6× → 20×.
  - Dynamické tagy (skupina „Bombora“): `{bombora_bundle_saving}` (úspora balíčku), `{bombora_bundle_saving_pct}`, `{bombora_bundle_qty}`, `{bombora_bundle_unit_price}`, `{bombora_bundle_variants_count}` (pro podmínku zobrazení sekce).
  - WPML: ID se překládají na aktuální jazyk, automatická rodina se počítá ve výchozím jazyce; na frontendu žádné pevné texty (popisky jsou v Bricks).
  - Nápověda u pole Up-selly v editaci produktu.

## [1.1.1] - 2026-11-24

### Přidáno
- Modul **Bombora Infinite Scroll** (repo `bombora-infinite-scroll`): automatické donačítání produktů ve výpisech, nastavení v *Bombora → Infinite Scroll*.

## [1.1.0] - 2026-11-23

### Přidáno
- Modul **Bombora Read More Toggle** (repo `bombora-read-more-toogle`, tag `[read]…[/read]`).
- **Převod do nové složky**: Smart Search (`zg-smart-search` → `bombora-smart-search`), Wine Nutrition (`wine-nutrition-manager` → `bombora-wine-nutrition`) a Read More Toggle (`read-more-toggle` → `bombora-read-more-toggle`). Tlačítko „Převést a aktualizovat na X“ ve dvou krocích: ověřený balíček → instalace nové složky → tichá deaktivace staré → (nový požadavek) aktivace nové → smazání staré složky bez `uninstall.php`, takže data a nastavení zůstanou. Při chybě aktivace se vrátí stará verze. Nedokončený převod jde dokončit tlačítkem „Dokončit převod“.
- Pojistka proti dvojímu načtení Manageru (např. druhá kopie ve složce `bombora-manager-main`).

### Změněno
- Všechny moduly se jmenují „Bombora …“ a jejich složky začínají `bombora-` (v adresáři pluginů jsou pod sebou).
- Stará složka modulu se neaktualizuje standardní cestou WordPressu – jen převodem.

## [1.0.1] - 2026-11-23

### Opraveno
- Zjištění poslední verze bez tokenu už nepoužívá GitHub API (limit 60 dotazů/h na IP – weby na stejném serveru ho vyčerpaly a v Manageru se zobrazovalo „—“). Verze se čte z přesměrování `github.com/<repo>/releases/latest`, balíčky z `releases/download/vX.Y.Z/` – ověření SHA-256 a struktury ZIPu beze změny.
- S konstantou `BOMBORA_GITHUB_TOKEN` se dál používá API, při jeho chybě se přejde na webovou cestu.
- Chyba kontroly se zobrazí v kartě modulu; po chybě se znovu zkouší po 15 min (dříve 1 h).

## [1.0.0] - 2026-11-23

### Přidáno
- Menu **Bombora** s přehledem modulů (Pop-up košík, Smart Search, Wine Nutrition): stav, nainstalovaná a poslední verze.
- Instalace modulů z GitHub Releases (bombora-tech), aktivace/deaktivace, aktualizace jedním klikem.
- Integrace do standardních aktualizací WordPressu (Nástěnka → Aktualizace, automatické aktualizace, WP-CLI) pro všechny moduly i Manager.

### Bezpečnost
- Zdroje pevně v katalogu, jen HTTPS a povolení hostitelé GitHubu, přesměrování bez tokenu.
- Každý balíček ověřen SHA-256 a kontrolou struktury ZIPu (jen očekávaná složka, žádný path traversal).
- Instalace jen s `install_plugins` + nonce, aktualizace s `update_plugins`, respektuje `DISALLOW_FILE_MODS`.
