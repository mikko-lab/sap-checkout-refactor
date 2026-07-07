# CONTEXT.md — osCommerce `checkout_process.php` -modernisointi

Kirjoitettu ennen kuin mihinkään koodiin kosketaan. Tarkoitus: kartoittaa
kohteena olevan tiedoston ja sen suorien riippuvuuksien nykyinen rakenne,
business-säännöt ja tietovirta niin, että AI-agentti (Claude Code) pystyy
toimimaan koodikannassa luotettavasti ilman että se joutuu arvaamaan
implisiittistä liiketoimintalogiikkaa.

Vastaa kick-off-promptin (`~/Downloads/claude-code-kickoff-prompt_1.md`)
kohtaa 1 ("CONTEXT.md — kirjoita tämä ENNEN kuin kosket koodiin").

---

## 1. Kohde ja skooppi

- **Tiedosto:** `catalog/checkout_process.php`, 354 riviä (rivi 355 tyhjä).
  Viimeksi muokattu osana osCommerce 2.3.4.1 -aikakautta, copyright-vuosi
  koodissa 2016.
- **Suorat riippuvuudet luettu kokonaan:**
  - `catalog/includes/classes/order.php` (433 riviä) — `order`-luokka
  - `catalog/includes/classes/order_total.php` (101 riviä) — `order_total`-luokka
  - `catalog/includes/classes/payment.php` (314 riviä) — `payment`-luokka
  - `catalog/includes/classes/shipping.php` (220 riviä) — `shipping`-luokka
- **Rajattu end-to-end-prosessi jota tämä PoC koskee:** tilauksen
  viimeistely: stock check → order-luonti (DB-insertit) → totals-käsittely
  → vahvistussähköposti → session-siivous.
- **Ei kosketa tässä vaiheessa:** `payment.php`:n ja `shipping.php`:n
  moduulien lataus-/valintalogiikka (rivit joissa `MODULE_PAYMENT_INSTALLED`
  jne. käsitellään) — checkout_process.php vain *kutsuu* valmiiksi
  konstruoituja olioita, ei rakenna moduulivalintaa. Näiden luokkien koko
  sisäinen toteutus jää tämän PoC:n scopen ulkopuolelle.

## 2. Ympäristö

- PHP 8.5.8 (Homebrew, asennettu tätä PoC:ia varten `brew install php`).
  **Riski:** koodi on kirjoitettu PHP 5.x/7.x-aikakaudella. Se käyttää jo
  valmiiksi PDO-pohjaista `OSC\OM\Db`-kääre-kerrosta (ei suoraa `mysql_*`-
  APIa), mikä on hyvä uutinen yhteensopivuudelle, mutta `var $foo, $bar;`
  -tyyppiset moni-propertyn `var`-esittelyt (esim. `order.php` rivi 12,
  `payment.php`/`shipping.php`/`order_total.php` rivi 13) ja dynaamiset
  propertyt (`$this->billing` asetetaan `order::query()`:ssä vaikka sitä ei
  ole esitelty luokan `var`-listassa) tuottavat PHP 8.2+:ssa deprecation-
  varoituksia ("Creation of dynamic property"). Ei korjata hiljaa — vain
  huomioitava jos testit alkavat valittaa deprecation-noticeista.
- Ei composer.json:ia, ei tests/-kansiota, ei PHPUnit-konfiguraatiota
  koko repossa. Testi-infra rakennetaan tyhjästä tätä PoC:ia varten.

## 3. checkout_process.php — rakenne rivi riviltä

1. **Rivit 14–41 — Guard-lausekkeet (esisto ennen varsinaista prosessia).**
   Ohjaavat pois jos: ei kirjautunut, ostoskori tyhjä, toimitustapaa ei
   valittu, maksutapaa ei valittu (vain jos maksumoduuleja on asennettu),
   cartID ei täsmää session cartID:n kanssa (hack-suoja). **Nämä ovat HTTP-
   redirect-sivuvaikutuksia (`OSCOM::redirect`) — eivät kuulu rajattuun
   end-to-end-ydinprosessiin, mutta ovat edellytys sille että ydinprosessi
   ylipäätään suoritetaan turvallisesti.**
2. **Rivit 46–54 — Moduulien konstruointi.** `payment`, `shipping`, `order`
   instantioidaan. **Huomio:** `$shipping_modules`-oliota (rivi 51) ei
   käytetä enää missään checkout_process.php:n myöhemmässä koodissa sen
   jälkeen kun se on luotu — ainoastaan konstruktorin sivuvaikutukset
   (moduuliluokkien lataus `$GLOBALS`:iin) voisivat teoriassa olla
   relevantteja, mutta mitään myöhempää koodia ei löydy joka lukisi näitä
   globaaleja tässä tiedostossa. **Avoin kysymys, ks. kohta 6.**
3. **Rivit 56–68 — Stock check.** Katso kohta 4.
4. **Rivit 70–84 — Maksutavan validointi ja `update_status()`.** Varmistaa
   että valittu maksumoduuli on sama kuin session-arvo ja että se on
   `enabled`; muuten redirect takaisin `checkout_payment.php`:hen
   virheviestillä.
5. **Rivit 86–92 — Order totals -käsittely.** `order_total->process()`
   ajaa kaikki asennetut order-total-moduulit (verot, alennukset, shipping-
   rivi jne.) ja palauttaa taulukon riveistä joita käytetään sekä
   `orders_total`-tauluun tallennukseen että sähköpostiin.
6. **Rivit 94–135 — `orders`-taulun insertti.** Iso literal-array asiakas-/
   toimitus-/laskutusosoitteesta ja maksutiedoista, tallennetaan
   `$OSCOM_Db->save('orders', $sql_data_array)`. `$insert_id` otetaan
   talteen kaikkea myöhempää käyttöä varten (FK muihin tauluihin).
7. **Rivit 137–146 — `orders_total`-rivit.** Yksi insertti per
   `order_totals`-taulukon alkio.
8. **Rivit 148–155 — `orders_status_history`-insertti.** Sisältää
   `customer_notified`-lipun joka on suoraan riippuvainen
   `SEND_EMAILS`-konfiguraatioarvosta (ei sähköpostin lähetyksen
   onnistumisesta — ks. kohta 5, epäselvyys).
9. **Rivit 160–290 — Per-tuote-silmukka.** Neljä eri vastuualuetta samassa
   silmukassa (ks. kohta 4–5 alla): (a) varastopäivitys + deaktivointi,
   (b) `products_ordered`-laskurin päivitys (bestseller-lista),
   (c) `orders_products`-insertti, (d) `orders_products_attributes`- ja
   `orders_products_download`-insertit, (e) sähköpostitekstin kerääminen
   merkkijonoon (`$products_ordered`).
10. **Rivit 292–330 — Vahvistussähköpostin muodostus ja lähetys.** Rakentaa
    `$email_order`-merkkijonon (kauppa, tilausnumero, tuotteet, hinnat,
    toimitusosoite jos ei virtuaalinen sisältö, laskutusosoite,
    maksutapa + `$OSCOM_PM->email_footer` jos asetettu), lähettää sen
    `Mail`-luokan kautta asiakkaalle ja tarvittaessa `SEND_EXTRA_ORDER_EMAILS_TO`
    -osoitteeseen.
11. **Rivit 340–351 — Siivous.** `payment_modules->after_process()`,
    ostoskorin resetointi, session-avainten `unset()`, redirect
    `checkout_success.php`:hen.

## 4. Varastotarkistus (stock check) — business-säännöt

Kaksi *erillistä*, ajallisesti eri kohdassa tapahtuvaa varasto-operaatiota,
joita ei pidä sekoittaa keskenään refaktoroinnissa:

**A) Ennakkotarkistus (rivit 57–68, konfiguraatio `STOCK_CHECK`)**
- Kutsuu `tep_check_stock($product_id, $qty)`
  (`includes/functions/general.php:65`), joka puolestaan kutsuu
  `tep_get_products_stock()` ja palauttaa **joko tyhjän merkkijonon TAI
  HTML-`<span>`-katkelman** ("out of stock" -viesti), ei booleania.
  checkout_process.php käyttää paluuarvoa vain totuusarvona
  (`if (tep_check_stock(...))`) — HTML-sisältö itsessään heitetään pois.
  Tämä on implisiittinen sopimus: *minkä tahansa ei-tyhjän merkkijonon
  paluu tarkoittaa "loppu varastosta"*. Refaktoroinnissa tämä pitää
  säilyttää täsmälleen (esim. palauttamalla puhdas boolean joka lasketaan
  samalla `stock_left < 0` -kaavalla), mutta HTML-riippuvuutta ei pidä
  viedä uuteen, testattavaan yksikköön.
- Jos `STOCK_ALLOW_CHECKOUT != 'true'` JA jokin tuote oli loppu, koko
  prosessi keskeytetään `redirect('shopping_cart.php')`-kutsulla **ennen**
  mitään DB-kirjoitusta. Tämä on osa rajattua end-to-end-prosessia
  (stock check -askel).

**B) Jälkikäteinen varastopäivitys (rivit 162–210, konfiguraatio
`STOCK_LIMITED`)**
- Tapahtuu vasta *tilauksen tallennuksen jälkeen*, per-tuote-silmukassa.
- Kaksi eri SQL-kyselyä riippuen `DOWNLOAD_ENABLED`-lipusta: jos ladattavat
  tuotteet ovat käytössä, kysely liittää `products_attributes_download`-
  taulun mukaan attribuutti-spesifisen tiedoston tarkistamiseksi. **Avoin
  kysymys, ks. kohta 6:** miksi attribuutti-spesifinen kysely tehdään vain
  kun tuotteella *on* attribuutteja (`is_array($products_attributes)`) — ei
  koodissa selitetty, oletettavasti liittyy siihen että ladattavan tiedoston
  varasto on sidottu tiettyyn attribuuttikombinaatioon (esim. tiedostokoko/
  kielikohtainen versio), ei koko tuotteeseen.
- **Rivi 195–196 — todennettu bugi, ei arvaus.** Rivin 195 kommentti
  sanoo "do not decrement quantities if products_attributes_filename
  exists", mutta rivin 196 ehto `(DOWNLOAD_ENABLED != 'true') ||
  tep_not_null($Qstock->value('products_attributes_filename'))` tekee
  päinvastoin: se **vähentää** varastoa juuri silloin kun
  `products_attributes_filename` ON asetettu (ja jättää vähentämättä kun
  sitä EI ole, silloin kun `DOWNLOAD_ENABLED == 'true'`). Todennettu
  `git blame`:lla: 2006 kommentti (`0c96314e`) kuvaa alkuperäistä, oikeaa
  logiikkaa `(!$stock_values['products_attributes_filename'])`; commit
  `619b10002` ("db class usage", 2015-04-16, Harald Ponce de Leon) korvasi
  tämän mekaanisesti `tep_not_null(...)`:lla DB-kääre-migraation
  yhteydessä — mutta `tep_not_null($x)` on **looginen vastakohta**
  `!$x`:lle, ei sen synonyymi. Kyseessä on siis vahingossa käänteiseksi
  muuttunut ehto yhden rivin API-siivouksen sivutuotteena, ei
  tarkoituksellinen muutos (commit-viesti ja diffin muu sisältö ovat
  puhdasta 1:1-syntaksiporttausta `tep_db_query()`:sta `$OSCOM_Db`:hen).
  Bugi on edelleen läsnä upstream-repon nykyisessä masterissa (3000+
  committia myöhemmin). **Refaktorointi säilyttää nykyisen (bugisen)
  käytöksen identtisenä** — ei korjata hiljaa osana rakenteellista
  siirtoa. Kirjattu myös DECISIONS.md:hen.
- Jos varasto menee alle 1 JA `STOCK_ALLOW_CHECKOUT == 'false'`, tuote
  **deaktivoidaan** (`products_status = '0'`). Huomaa epäsymmetria: A-kohdan
  esitarkistus käyttää `STOCK_ALLOW_CHECKOUT != 'true'` (merkkijonovertailu
  poikkeavaan suuntaan), B-kohta käyttää `STOCK_ALLOW_CHECKOUT == 'false'`.
  Molemmat konfiguraatioarvot ovat merkkijonoja tietokannassa (`'true'`/
  `'false'`) — toiminnallisesti sama looginen ehto, mutta kirjoitettu kahdella
  eri tyylillä. Ei bugi, mutta säilytettävä molemmat vertailusuunnat täsmälleen
  refaktoroinnissa dokumentoinnin/lukukelpoisuuden vuoksi, koska emme tiedä
  onko eroon tarkoitushakuinen syy.
- `products_ordered`-sarrus (bestseller-laskuri, rivit 213–216) päivittyy
  **aina**, riippumatta `STOCK_LIMITED`-asetuksesta.

## 5. Vahvistussähköposti — business-säännöt

- Sähköposti lähetetään **aina** riippumatta `SEND_EMAILS`-asetuksesta.
  `SEND_EMAILS` vaikuttaa **vain** `orders_status_history.customer_notified`
  -lippuun (rivi 148), ei siihen lähetetäänkö viesti oikeasti. **Tämä
  näyttää epäjohdonmukaiselta järjestelmän nimeltä ("send emails" pitäisi
  ohjata lähetystä, ei vain lokimerkintää) mutta on koodissa niin luettuna
  — merkitty avoimeksi kysymykseksi, EI korjata refaktoroinnin yhteydessä
  aiheettomasti muuttamalla toiminnallista käytöstä.**
- Toimitusosoite sisällytetään sähköpostiin vain jos
  `$order->content_type != 'virtual'`.
- Maksutavan footer (`$OSCOM_PM->email_footer`) sisällytetään vain jos se on
  asetettu payment-moduulin instanssiin.
- `SEND_EXTRA_ORDER_EMAILS_TO` on erillinen, valinnainen toinen
  vastaanottaja (esim. kaupan omistaja) — sama viestirunko, eri
  `Mail`-instanssi.

## 6. Avoimet kysymykset (ei arvattu, tarkistettava tai jätettävä avoimeksi refaktoroinnissa)

1. **`$shipping_modules` (checkout_process.php rivi 51) vaikuttaa
   käyttämättömältä** tässä tiedostossa sen instantioinnin jälkeen. Onko
   tämä tarkoituksellinen (varmistaa sivuvaikutuksena että oikea
   shipping-moduuli on ladattu `$GLOBALS`:iin jotain implisiittistä,
   tässä tiedostossa näkymätöntä myöhempää käyttöä varten, esim.
   `application_bottom.php`:n kautta), vai kuollutta koodia aiemmasta
   versiosta? **En poista enkä oleta — säilytetään instantiointi
   sellaisenaan orkestrointikerroksessa.**
2. **`SEND_EMAILS` ohjaa vain `customer_notified`-lippua, ei lähetystä
   itseään** (kohta 5). Toiminnallinen kummallisuus, säilytetään
   sellaisenaan.
3. **Attribuutti-spesifinen stock-kysely ladattaville tuotteille**
   (kohta 4B) — looginen päättely on tehty koodin lukemisesta, ei
   vahvistettu ulkopuolisesta lähteestä (esim. commit-historiasta tai
   dokumentaatiosta). Jos tälle löytyy myöhemmin selkeämpi lähde, päivitä
   tämä kohta.
4. **`STOCK_ALLOW_CHECKOUT != 'true'` vs. `== 'false'`** (kohta 4) —
   toiminnallisesti identtinen kun arvo on aina `'true'`/`'false'`, mutta
   eri kirjoitusasu antaa mahdollisuuden käyttäytymiseroon jos arvo on
   joskus jotain muuta (esim. NULL tai tyhjä merkkijono asennuksen
   siirtymävaiheessa). Ei muuteta, vain dokumentoitu.

## 6a. Havaittu rivi riviltä -tarkastelun aikana (persistointiyksikköä varten)

- **Rivi 260** (`$Qattributes->bindInt(':products_id', $order->products[$i]['id'])`)
  sitoo attribuuttihaun `:products_id`-parametrin **suoraan** `$order->
  products[$i]['id']`-arvolla, EI `tep_get_prid(...)`-käsitellyllä arvolla,
  toisin kuin kaikki muut tämän tiedoston `:products_id`-sidonnat (esim.
  rivit 180, 190, 215, 219). Koska `bindInt()` tekee joka tapauksessa
  int-tyyppipakotuksen ja PHP:n numeerinen merkkijonon tulkinta lukee
  johtavat numerot (esim. `(int)"12{1}"` === `12`), lopputulos on
  käytännössä todennäköisesti sama kuin `tep_get_prid()`:n kanssa — mutta
  tätä ei ole vahvistettu `bindInt()`:n tarkasta toteutuksesta asti, joten
  merkitään epäjohdonmukaisuudeksi eikä oleteta vaarattomaksi. Säilytetään
  täsmälleen alkuperäisen rivin mukaisena (raaka `id`, ei `tep_get_prid()`).

## 7. Ulkoinen infra johon uusi koodi saa nojata (`OSC\OM`)

- `Registry` (47 riv.) — service-locator (`Registry::get('Db')`,
  `Registry::get('Language')`, `Registry::exists($code)`).
- `Db` (744 riv.) — PDO-kääre. Relevantit metodit tässä scopessa:
  `prepare($sql)`, `save($table, array $data, array $where = null)`,
  `lastInsertId()`.
- `DbStatement` — kyselyn tulosolio. Relevantit metodit:
  `bindInt`, `bindDecimal`, `bindValue`, `execute()` (peritty PDOStatement-
  tyylisesti), `fetch()`, `value($col)`, `valueInt($col)`,
  `valueDecimal($col)`, `hasValue($col)`, `toArray()`.
- `Mail` (421 riv.) — `new Mail($to, $to_name, $from, $from_name, $subject)`,
  `->setBody($text)`, `->send()`.
- `HTML` — käytetään vain `HTML::outputProtected()`-kutsussa kommenttien
  esittämiseen sähköpostissa (rivi 299).
- `OSCOM` — `OSCOM::redirect()`, `OSCOM::getDef()` (kielikäännökset),
  `OSCOM::link()`.

Näitä ei kierretä uusissa yksiköissä — kick-off-prompti vaatii
inkrementaalista askelta olemassa olevan `OSCOM\OM`-arkkitehtuurin *sisällä*,
ei vierasta uudelleenkirjoitusta.

## 8. Mitä TÄMÄ PoC ei tee

- Ei kirjoita koko 1357 rivin checkout-flow'ta uusiksi (kickoff-promptin
  eksplisiittinen rajaus) — vain edellä kuvattu tilauksen viimeistely-askel
  näistä viidestä tiedostosta.
- Ei muuta `payment.php`:n/`shipping.php`:n moduulinvalintalogiikkaa.
- Ei korjaa kohdassa 6 listattuja kummallisuuksia — ne dokumentoidaan
  `DECISIONS.md`:ssä jos ne osoittautuvat aidoiksi bugeiksi, mutta
  toiminnallinen käytös säilyy identtisenä.
