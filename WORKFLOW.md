# WORKFLOW.md — miten tämä PoC oikeasti eteni

Tarkoitus: dokumentoida rehellisesti koko prosessi, mukaan lukien se mikä
EI toiminut ensimmäisellä yrityksellä. Tämä ei ole jälkikäteen siloiteltu
kertomus — löydökset ja korjaukset alla ovat samassa järjestyksessä kuin
ne oikeasti tapahtuivat, ja committien aikaleimat (`git log`) ovat
tarkistettavissa.

---

## 1. Mitä kontekstia annettiin missäkin vaiheessa, ja miksi

1. **Ensimmäinen konteksti oli epäselvä siitä KUKA tekee työn.** Käyttäjä
   kuvasi ensin suunnitelman ikään kuin se olisi jo annettu erilliselle
   "Code"-agentille, ja pyysi minua ("tuo tiedostot tänne kun valmiit")
   tarkistamaan lopputuotokset myöhemmin. Tulkitsin tämän aluksi kirjaimel-
   lisesti — että toinen istunto tekisi työn ja toisin vain valmiit
   dokumentit tarkistettavaksi. Vasta kolmannen korjauksen jälkeen
   ("sinä teet työn, olet Code") kävi selväksi että minun piti suorittaa
   koko PoC itse tässä istunnossa. **Tämä oli oikea, aiheellinen
   epäselvyys — ei jotain jonka olisi pitänyt olla minulle itsestään
   selvää etukäteen** — koska viestin muotoilu oli aidosti kahdella tapaa
   luettavissa. Kirjattu tähän koska se maksoi kolme edestakaista
   viestiä ennen kuin varsinainen työ pääsi alkamaan.
2. **Kick-off-prompti** (`~/Downloads/claude-code-kickoff-prompt_1.md`)
   annettiin kokonaisena tiedostona neljännessä viestissä. Se sisälsi
   tarkan scopen (`checkout_process.php` + 4 riippuvuutta), pakolliset
   lopputuotokset, ja — tärkeimpänä — "Työskentelytapa kesken projektin"
   -osion joka nimenomaisesti vaati pysähtymistä ennen isoja rakenteellisia
   päätöksiä ja rehellistä dokumentaatiota myös epäonnistumisista.
3. **Ympäristö oli tyhjä taulu.** PHP ja Composer eivät olleet asennettuna
   koneelle ollenkaan; ne piti asentaa Homebrew'lla ennen kuin mitään
   pystyi ajamaan. Itse repo (osCommerce2) ei sisältänyt `composer.json`:ia,
   `tests/`-kansiota eikä PHPUnit-konfiguraatiota — testi-infra piti
   rakentaa kokonaan tyhjästä.
4. **Kesken projektin annettu tarkennus:** käyttäjä täsmensi vielä erikseen
   että `composer.json`:in autoload-piiri saa kattaa VAIN uuden
   `OSC\OM\Checkout`-nimiavaruuden, ei koko osCommerce-koodikantaa — ja
   pyysi kirjaamaan tämän DECISIONS.md:hen "Clean Core" -analogiana
   (SAP:n oma termi S/4HANA-laajennettavuudelle). Tämä tuli juuri ennen
   kuin `composer.json` kirjoitettiin, joten se ohjasi suoraan
   toteutusta eikä ollut jälkikäteinen korjaus.
5. **Nimiavaruus/kansiorakenne-päätös pysäytettiin eksplisiittisesti**
   ennen yhtään extraction-koodia (ks. kohta 3 alla) — kick-off-promptin
   nimenomainen vaatimus, ei oma aloitteeni.

## 2. Mikä toimi hyvin

- **CONTEXT.md:n rivi riviltä -kartoitus piti paikkansa täydellisesti
  `OrderConfirmationEmail`-yksikölle**: kaikki 6 testiä menivät läpi
  ensimmäisellä ajolla, ilman yhtään korjausta. Tämä oli suoraan
  seurausta siitä että sähköpostin rakenne (rivit 292–330) luettiin ja
  kirjattiin CONTEXT.md:hen huolellisesti ehto ehdolta ennen koodin
  kirjoittamista.
- **Aidon `general.php`:n käyttäminen testeissä** (`tep_get_prid()`,
  `tep_not_null()`) stubbien kirjoittamisen sijaan poisti kokonaisen
  virheluokan: ei tarvinnut arvata miten nämä funktiot käyttäytyvät
  reunatapauksissa (esim. `tep_get_prid("12{1}")`).
- **Neljä yksikköä (StockChecker, OrderPersister, OrderConfirmationEmail,
  CheckoutOrchestrator) koostuivat yhteen ilman rakenteellista
  uudelleentyöstöä integraatiovaiheessa** — orkestraattorin 7 testiä
  vaativat vain kaksi pientä korjausta, ja molemmat olivat testidatan
  puutteita (ks. kohta 3), eivät tuotantokoodin virheitä.
- **Pysäytyskohta nimiavaruudesta käytettiin oikeasti päätöksentekoon**,
  ei muodollisuutena — käyttäjä valitsi vaihtoehdon esitetyistä kolmesta,
  ja seuraava käyttäjän tarkennus (Clean Core -rajaus) rakentui suoraan
  sen päälle.

## 3. Mikä EI toiminut — tärkein osio

### 3.1 CONTEXT.md:n ensimmäinen versio oli väärässä juuri siitä säännöstä jota kannatti eniten epäillä

Kirjoitin CONTEXT.md:n kohdan 4B (jälkikäteinen varastopäivitys) rivin 195
kommentin perusteella: *"do not decrement quantities if
products_attributes_filename exists"*. Toteutin `StockChecker`:n ja sen
ensimmäisen testin tämän — näennäisesti järkevän — tulkinnan mukaisesti.

**Testi kaatui.** `testDownloadableProductWithAttachedFileIsNotDecremented`
epäonnistui, koska oma (koodin rivi riviltä uskollisesti kopioitu)
`StockChecker`-toteutukseni teki päinvastoin kuin testini odotti. Tässä
kohtaa oli kaksi mahdollisuutta: joko toteutukseni oli väärä, tai
CONTEXT.md:n (kommenttiin perustuva) tulkinta oli väärä.

Tarkistin `git blame` + `git show 619b10002` -komennoilla: vuoden 2006
koodi vastasi kommenttia (`!$stock_values['products_attributes_filename']`),
mutta commit `619b10002` ("db class usage", 2015-04-16) korvasi tämän
`tep_not_null(...)`:lla DB-kääre-migraation yhteydessä — looginen
**vastakohta**, ei sama asia. Muu osa samasta commitista on puhdasta
1:1-syntaksiporttausta, joten kyseessä vaikuttaa olevan vahingossa
tapahtunut etumerkin kääntyminen, ei tarkoituksellinen muutos.

**Korjasin CONTEXT.md:n** vastaamaan koodin todellista (bugista)
käytöstä, korjasin testit kuvaamaan oikeaa odotettua lopputulosta, ja
kirjasin löydöksen `DECISIONS.md`:hen täydellä evidenssiketjulla.
`StockChecker`-toteutukseni itsessään ei tarvinnut mitään korjausta —
se oli koko ajan uskollinen koodille, vain oma dokumentaationi ja
ensimmäinen testini olivat vääriä.

**Miksi tämä on tärkein löydös koko prosessissa:** tämä on juuri se
tilanne jota kick-off-prompti varoitti ("älä oleta mitään
business-säännöistä joita et näe koodissa") — paitsi että tässä
tapauksessa AI EI arvannut, vaan luki koodin kommentin ja uskoi sitä
liikaa koodin todellisen totuusarvon sijaan. Vasta suoritettava testi,
ei koodin uudelleenlukeminen, paljasti virheen.

### 3.2 FakeDbStatement ei toistanut oikeaa Db-kääreen implisiittistä hakukäytöstä

`OrderPersisterTest`:n attribuutti-testit palauttivat tyhjiä arvoja
riippumatta annetusta testidatasta. Syy: alkuperäinen
`checkout_process.php` (rivit 259–271) ei koskaan kutsu
`$Qattributes->fetch()` eksplisiittisesti ennen `->value()`-kutsuja —
koska oikea `OSC\OM\DbStatement::valueMixed()` tekee tämän
automaattisesti (`if (!isset($this->result)) { $this->fetch(); }`).
Oma `FakeDbStatement`-tuplani vaati eksplisiittisen `fetch()`-kutsun,
joten se ei koskaan palauttanut mitään dataa kun sitä ei kutsuttu —
juuri niin kuin alkuperäinen koodi EI kutsu sitä. Korjasin
`FakeDbStatement`:n toistamaan saman lazy-fetch-käytöksen lukemalla
oikean `DbStatement.php`:n lähdekoodin. Kirjattu `DECISIONS.md`:hen.

### 3.3 Kaksi pientä testidatavirhettä orkestraattorin testeissä

- Ensimmäinen `CheckoutOrchestratorTest`-ajo epäonnistui kuuteen
  `Undefined array key "value"` -virheeseen: testifixturen
  `orderTotals`-taulukosta puuttuivat `value`/`code`/`sort_order`-avaimet
  joita `OrderPersister::persistOrderTotals()` odottaa. Korjaus:
  täydensin fixturen.
- `testStockNotLimitedSkipsStockUpdateButStillCountsOrder` epäonnistui
  koska suodatinlausekkeeni (`isset($call['data']['products_quantity'])`)
  osui myös `orders_products`-tauluun (jolla on oma
  `products_quantity`-sarakkeensa, tilatun määrän eikä varaston
  jäljelläolevan määrän tallentamiseen), ei vain `products`-tauluun.
  Korjaus: tarkensin suodattimen tarkistamaan myös taulun nimen.

Molemmat olivat aitoja mutta pieniä testinkirjoitusvirheitä, ei
tuotantokoodin bugeja — havaittu ja korjattu välittömästi testiajon
perusteella, ei vaatinut erillistä tutkimista.

## 4. Konkreettiset pysäytyskohdat

1. **Ennen yhtään extraction-koodia**: kysyin käyttäjältä
   `AskUserQuestion`-työkalulla mihin nimiavaruuteen/kansiorakenteeseen
   uudet luokat menevät, kolmella konkreettisella vaihtoehdolla
   (`OSC\OM\Checkout`, nimiavaruudeton `classes/checkout/`, tai erillinen
   `src/`). Käyttäjä valitsi ensimmäisen. Ei arvattu.
2. **Kohdassa 3.1 kuvattu pysäytys**: kun testi paljasti ristiriidan
   CONTEXT.md:n ja koodin välillä, pysäytin extraktion kokonaan,
   suoritin `git blame`/`git show`-tutkimuksen ennen kuin kirjoitin
   yhtään enempää `StockChecker`-koodia, ja päivitin CONTEXT.md:n ennen
   kuin jatkoin.
3. Jokainen yksikkö (`StockChecker`, `OrderPersister`,
   `OrderConfirmationEmail`, `CheckoutOrchestrator`) ajettiin PHPUnitilla
   välittömästi kirjoittamisen jälkeen, ei vasta lopussa — komennot ja
   tulosteet kohdassa 5.

## 5. Testikomennot ja tulosteet

Ympäristö (asennettu tätä PoC:ia varten):

```
$ php --version
PHP 8.5.8 (cli) (built: Jul  1 2026 03:46:27) (NTS)

$ composer --version
Composer version 2.10.2 2026-07-01 11:24:45
```

Lopullinen täysi testiajo:

```
$ vendor/bin/phpunit
PHP Deprecated:  tep_parse_search_string(): Optional parameter $search_str
declared before required parameter $objects is implicitly treated as a
required parameter in catalog/includes/functions/general.php on line 585

PHPUnit 9.6.35 by Sebastian Bergmann and contributors.

..................................                                34 / 34 (100%)

Time: 00:00.011, Memory: 6.00 MB

OK (34 tests, 73 assertions)
```

Testijakauma:

| Tiedosto | Testejä |
|---|---|
| `tests/Checkout/StockCheckerTest.php` | 11 |
| `tests/Checkout/OrderPersisterTest.php` | 10 |
| `tests/Checkout/OrderConfirmationEmailTest.php` | 6 |
| `tests/Checkout/CheckoutOrchestratorTest.php` | 7 |
| **Yhteensä** | **34** |

Deprecation-varoitus `general.php`:n rivillä 585 on olemassa olevaa,
tämän PoC:in scopen ulkopuolista legacy-koodia (PHP 8:n
optional-ennen-required-parametri-sääntö) — ei korjattu, koska
`general.php` ei ole yksi neljästä rajatusta riippuvuustiedostosta.
Kirjattu tähän ympäristöhavaintona, ei piilotettu.

## 6. Karkea tuottavuusarvio

**Todennettu, ei arvattu aika tälle työskentelytavalle:** `git log` ja
Homebrew'n asennusaikaleimat antavat tarkan, jälkikäteen todistettavan
ajan tälle istunnolle:

```
17:44:12  PHP + Composer asennus valmis (brew-reseptin aikaleima)
17:48:33  CONTEXT.md commit (ensimmäinen commit tässä PoC:issa)
18:16:44  DECISIONS.md commit (viimeinen commit ennen WORKFLOW.md:tä)
```

→ **32 minuuttia 32 sekuntia** asennuksen valmistumisesta viimeiseen
committiin: CONTEXT.md, 4 yksikköä + 34 testiä, ja DECISIONS.md. Tämän
lisäksi tuli reposetup (kloonaus, remote-vaihto, `composer install`) ja
tämä WORKFLOW.md-tiedosto, joita ei ole laskettu mukaan yllä olevaan
lukuun.

**Manuaalinen, ei-AI-avusteinen arvio samasta scopesta** (kokenut
PHP-kehittäjä, EI ennalta tuttu juuri tämän osCommerce-version
`OSC\OM`-arkkitehtuurin kanssa):

- Viiden tiedoston (1422 riviä) + kolmen infra-luokan
  (`Db`/`DbStatement`/`Registry`) lukeminen niin hyvin että
  business-säännöt on turvallista eriyttää: 1,5–3 h.
- `composer.json`/PSR-4/PHPUnit-pystytys tyhjästä + rajauspäätös: 0,5–1 h.
- Neljän luokan + 34 mielekkään testin kirjoittaminen SAMALLA
  uskollisuustasolla — mukaan lukien kohdassa 3.1 kuvatun bugin
  löytäminen `git blame`:lla, mikä on realistisesti oma 20–40 minuutin
  sivupolkunsa kun joku ensin huomaa ristiriidan: 3–6 h.
- CONTEXT.md/DECISIONS.md/WORKFLOW.md-tasoisen dokumentaation
  kirjoittaminen (usein jätetään kokonaan tekemättä oikeissa
  refaktoroinneissa aikapaineen alla): 1–2 h.

**Yhteensä manuaalisesti: karkeasti 6–12 tuntia** keskittynyttä,
kokenutta kehittäjäaikaa — ja rehellisesti sanottuna kohdan 3.1 bugi
jäisi todennäköisesti kokonaan huomaamatta ilman erillistä
testien-kirjoitus-vaihetta, koska `git blame`-arkeologia on juuri se
askel joka jää tekemättä aikapaineen alla. Moni kehittäjä joko luottaisi
kommenttiin (ja "korjaisi" koodin hiljaa, muuttaen toiminnallisuutta) tai
luottaisi koodiin (eikä koskaan huomaisi ristiriitaa).

**Suhdeluku: karkeasti 11–22×** (32 min vs. 6–12 h). Tämä on YHDEN ajon
tulos YHDEN arvioijan (minun) toimesta, ei riippumattomasti
vahvistettu — suhdeluku on suuntaa-antava, ei tieteellinen mittaus.
Ajansäästö keskittyy lukemis-/jäljitysnopeuteen ja mekaaniseen
testien kirjoittamiseen, ei siihen "onko extraction-rajaus oikea"
-harkintaan, joka vaati edelleen aidon, käyttäjän välittämän
pysäytyskohdan (kohta 4.1).

## 7. Pullonkaulat ja skaalaussuositukset

- **Pullonkaula 1 — nolla testi-infraa alussa.** Tämä on kertaluontoinen
  kustannus per repo, ei per tiedosto — jos tätä mallia jatketaan koko
  1357 rivin checkout-flow'hun, tämä kustannus on jo maksettu.
- **Pullonkaula 2 — AI:n oma CONTEXT.md-luonnos ei ole luotettava
  ensimmäisellä lukemalla.** Kohta 3.1 on suora todiste: väärä tulkinta
  syntyi huolellisesta rivi riviltä -lukemisesta, ei laiskuudesta. Se
  paljastui vasta suoritettavan testin kautta. **Skaalaussuositus:**
  kohtele AI:n kirjoittamaa CONTEXT.md:tä hypoteesina joka pitää
  koetella suorittamalla testi, ei totuutena joka on vahvistettu sillä
  että "AI luki koodin huolellisesti". Budjetoi skaalauksessa aikaa
  nimenomaan tälle "testi paljasti ristiriidan kesken yksikön" -vaiheelle,
  ei vain alkulukemiselle.
- **Pullonkaula 3 — legacy-infran implisiittinen käytös pitää
  reverse-engineerata lähdekoodista, ei dokumentaatiosta.**
  `DbStatement`:n lazy-fetch-käytös (kohta 3.2) on tästä esimerkki. Joka
  ikinen lisätiedosto scopeen (esim. `payment.php`/`shipping.php`:n
  moduulinvalintalogiikka, jota tämä PoC ei koskenut) tuo todennäköisesti
  lisää tällaisia yllätyksiä.
- **Pullonkaula 4 — pysäytyskohdat eivät skaalaa lineaarisesti.** Tässä
  PoC:issa tuli kaksi aitoa "onko tämä bugi vai tarkoituksellista"
  -löydöstä (stock-decrement-inversio, raaka id vs. tep_get_prid).
  Koko 1357 rivin flow'ssa näitä olisi todennäköisesti moninkertainen
  määrä, ja jokainen vaatii oman pysäytyksen + git-arkeologian.
  **Suositus:** koko checkout-flow'n skaalauksessa, kokoa nämä yhdeksi
  erilliseksi "epäilyttävät kommentti/koodi-ristiriidat" -tarkistuskierrokseksi
  ennen extraktion aloittamista sen sijaan että pysähdytään jokaisen
  löydöksen kohdalla erikseen kesken yksikön kirjoittamisen.
- **Skaalaussuositus koko checkout-flow'lle (5 tiedostoa, 1357 riviä):**
  tämä PoC kosketti vain tilauksen viimeistely-askelta (~194 riviä
  354:stä `checkout_process.php`:ssä, plus siivuja neljästä
  riippuvuudesta). Koko flow sisältää `checkout_shipping.php`,
  `checkout_payment.php`, ja — merkittävimpänä — `payment.php`:n/
  `shipping.php`:n moduulinvalintalogiikan, jonka tämä PoC tietoisesti
  rajasi pois (CONTEXT.md kohta 1). Tuo valintalogiikka on huomattavasti
  dynaamisempaa (`$GLOBALS`-pohjainen luokkien lataus, merkkijonopohjaiset
  moduulinimet) ja vaatisi todennäköisesti erilaisen testausstrategian
  kuin suora konstruktori-injektio — esimerkiksi pienen adapter/interface-
  kerroksen per moduulityyppi `Db`-tason tuplien sijaan.
