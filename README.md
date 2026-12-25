# EasyVerein OIDC fuer Joomla 6

Dieses Joomla-Erweiterungspaket verbindet Joomla 6 mit EasyVerein als
OpenID-Connect-Anbieter und ist abwaertskompatibel mit Joomla 5.
Es ermoeglicht die Anmeldung im Frontend
und optional im Administratorbereich. Benutzer, Gruppen und ausgewaehlte
Profildaten koennen anhand konfigurierbarer EasyVerein-Claims synchronisiert
werden. Lokale, nicht zugeordnete Joomla-Gruppen koennen erhalten bleiben.

Autor und Maintainer: **Robert Banniza**

Inhalt:
- Komponente: com_easyverein_oidc
- Modul: mod_easyverein_oidc_login
- Administrator-Modul: mod_easyverein_oidc_admin
- Authentifizierungs-Plugin: authentication/easyverein_oidc
- Package: pkg_easyverein_oidc

Features:
- OpenID Connect Login gegen EasyVerein
- Scope-Konfiguration (z. B. openid profile myself custom)
- Claim-Mapping auf Joomla-Benutzerfelder
- Gruppen-Synchronisierung mit Mapping von EasyVerein-Gruppen auf Joomla-Gruppen
- Option, nicht verwaltete Joomla-Gruppen zu behalten
- Avatar-Synchronisierung aus dem Claim picture
- Frontend-Modul mit Login-Button, Begruessung und optionalem Avatar
- Separates Backend-Modul fuer den Login auf der Joomla-Administratorseite
- Sprachdateien fuer Deutsch, Englisch, Italienisch, Franzoesisch und Spanisch
- Entwickelt fuer Joomla 6 und abwaertskompatibel mit Joomla 5; Joomla 6.2.2 benoetigt das
  Joomla-6-Abwaertskompatibilitaetsplugin nicht.

Wichtige Backend-Felder (Komponente -> Optionen):
1. OIDC Connection
- OpenID Configuration URL
- Client ID
- Client Secret
- Redirect URIs fuer Frontend-Login, Backend-Login und Claim-Test. Alle drei
  angezeigten URIs beim EasyVerein-OIDC-Client registrieren.
- Scopes: openid profile myself custom

2. Claim and Group Mapping
- Claim mapping (JSON)
  Beispiel fuer Standardfelder:
  {
    "username": "username|preferred_username|sub",
    "name": "name|given_name family_name|myself.name",
    "email": "email|myself.primary_email",
    "external_id": "",
    "avatar": "picture|profile.picture|myself.profile_picture",
    "nickname": ""
  }

  - Alternativen werden von links nach rechts ausgewertet. Ein nicht leerer
    Spitzname ueberschreibt den Anzeigenamen.
  - Mit & lassen sich Claims und in doppelte Anfuehrungszeichen gesetzter fester
    Text verbinden, z. B. myself.street & " " & myself.address_suffix. Fuer
    Anfuehrungszeichen bzw. Backslash im Text \" bzw. \\ schreiben (JSON-Syntax).
    & bindet staerker als |: missing & " " & other | fallback. Fehlen alle Claims
    eines zusammengesetzten Ausdrucks, wird die Alternative verwendet; ansonsten
    werden fehlende Teile leer eingefuegt und aeussere Leerzeichen entfernt.
    Reiner statischer Text wie "Unbekannt" ist ebenfalls moeglich. Ungueltige
    Formeln liefern keinen Wert. Alte Formeln wie given_name family_name bleiben
    unterstuetzt. Formeln in der Tabelle direkt bearbeiten und speichern.
  - Aufteilen: `(myself.address1, " ", 1, R)` liefert bei `Dr. Zuber-Strasse 6B`
    den Wert `6B`, `(myself.address1, " ", -1, L)` liefert `Dr. Zuber-Strasse`.
    Syntax: `(Claim-Pfad, "Trennzeichen", Position, Richtung)`; das Trennzeichen
    ist ein nicht leerer JSON-Text. L/R bezeichnet links/rechts. Eine positive
    Position (ab 1) liefert das entsprechende Teilstueck von dieser Seite; bei
    einer negativen Position werden so viele Teilstuecke von der anderen Seite
    entfernt und der Rest auf der angegebenen Seite zusammen mit seinen
    Trennzeichen behalten. Ohne Trennzeichen gibt Position 1 den ganzen Wert
    zurueck; nicht vorhandene Positionen und ein leerer Rest liefern keinen Wert,
    sodass eine Alternative greifen kann. Position 0 und ungueltige Syntax sind
    unzulaessig. Ausdruecke koennen mit & und | kombiniert werden.
  - Eine numerische external_id wird als Joomla-Benutzer-ID interpretiert.
    EasyVerein-sub und myself.id sind keine Joomla-IDs und duerfen nicht dafuer
    verwendet werden. Das Feld im Zweifel leer lassen.
  - Bestehende gespeicherte Mappings werden beim Upgrade nicht ueberschrieben.
  - Zuordnungen fuer Joomla-Profilfelder und veroeffentlichte Benutzerfelder sind
    ebenfalls moeglich. Das Joomla-Plugin Benutzer - Profil muss fuer Profilfelder
    aktiviert sein. Unterstuetzte Custom-Field-Typen: text, textarea, url, integer,
    list (nur Einfachauswahl) und radio. Bei list/radio den gespeicherten Optionswert
    liefern, nicht den sichtbaren Text. Nicht unterstuetzte Typen erscheinen nicht.
    Leere oder ungueltige Werte ueberschreiben bestehende Daten nicht. Zur Speicherung
    prueft Joomla die Berechtigung core.edit.value des angemeldeten Benutzers.
    Synchronisierung erfolgt beim Frontend-Login, nicht beim Claim-Test. Fehler
    werden als Warnung angezeigt; einzelne Schreibvorgaenge sind nicht atomar.

- Group claim paths
  Die Dropdowns zeigen Array-Pfade mit numerischen Eintraegen aus dem geladenen
  Claim-Test, z. B. groups oder myself.member_groups, statt einzelner Claims wie
  groups.0. Mehrere Pfade koennen hinzugefuegt werden. Bereits gespeicherte Pfade
  bleiben auch dann erhalten, wenn der Testbenutzer sie nicht enthaelt; nicht
  benoetigte Pfade koennen entfernt werden. Leere Arrays sind im Test nicht
  erkennbar. Ohne JavaScript bleibt das Textfeld als Fallback verfuegbar.

- Group map (visuell; intern JSON)
  Neue Installationen enthalten keine Gruppenzuordnungen. Jede Organisation
  muss ihre eigenen EasyVerein-Gruppen und Joomla-Ziele konfigurieren.
  Beispiel (Gruppennamen und IDs sind nur Platzhalter):
  {
    "Members": [10],
    "Board": [11]
  }
  Bereits gespeicherte Zuordnungen bleiben bei einem Upgrade unveraendert. Eine
  frueher gespeicherte Standardzuordnung muss bei Bedarf manuell entfernt werden.
  Werte koennen Joomla-Gruppen-IDs oder Gruppennamen sein. Einzelne Werte ohne
  Liste werden ebenfalls akzeptiert und beim Speichern im Editor in Listen
  umgewandelt. Andere ungueltige Strukturen muessen im JSON korrigiert werden;
  der Editor behaelt sie unveraendert. Ein ungueltiges Mapping verhindert den
  Login weiterhin, damit Gruppenrechte nicht versehentlich falsch gesetzt werden.

- Verwaltete Joomla-Gruppen ergeben sich ausschliesslich aus den Zielen aller
  Gruppenzuordnungen. Mehrere EasyVerein-Gruppen koennen dieselbe Joomla-Gruppe
  zuweisen. Zuvor manuell ausgewaehlte managed_group_ids werden ignoriert. Vor dem
  ersten Login nach dem Upgrade Zuordnungen und Gruppenerhalt pruefen!

- Keep unmanaged Joomla groups
  Wenn aktiv, bleiben lokale Joomla-Gruppen erhalten, die nicht im managed Set sind.
  Bei Nein werden nicht verwaltete Gruppen ebenfalls entfernt. Wuerde keine Gruppe
  uebrig bleiben, wird als Fallback die Joomla-Gruppe mit ID 2 zugewiesen.

3. Profile Sync
- Sync avatar image
- Avatar directory (Standard: images/easyverein-avatars)
- Default groups for new users

Entwicklung und Build:
- Benoetigt werden PHP 8.1 oder neuer mit den Erweiterungen `zip` und
  `simplexml`; fuer die JavaScript-Tests wird Node.js benoetigt.
- `bash build/build_package.sh` erstellt
  `build/dist/pkg_easyverein_oidc-<Version>-SNAPSHOT.zip`.
- Die Basisversion steht ausschliesslich in `VERSION`. Fuer die naechste Version
  diese Datei aendern und committen. Beim Build wird sie in alle fuenf Manifeste
  der ZIP-Datei geschrieben; die Quell-Manifeste dienen als Vorlagen und werden
  dabei nicht veraendert.
- Fuer lokale Release-Builds: `bash build/build_package.sh 1.0.0` oder
  `bash build/build_package.sh 1.0.0-rc.1`. Die Basisversion muss jeweils mit
  `VERSION` uebereinstimmen.
- Tests ausfuehren:
  `for file in tests/*_test.php; do php "$file" || exit 1; done` und
  `sh tests/run_group_fields.sh`.
- Generierte Dateien unter `build/dist/` werden nicht eingecheckt. Lokal bereits
  vorhandene Pakete und die Git-Historie bleiben erhalten.

GitHub Actions:
- Pushes auf Feature-Branches und Pull Requests durchlaufen zuerst Syntaxpruefungen
  und danach die PHP- und JavaScript-Tests; sie veroeffentlichen nichts. Die Tests
  verwenden PHP 8.1, 8.3, 8.4, 8.5 und 8.6 und ersetzen keinen Test in Joomla selbst.
- Ein erfolgreicher Push auf `pre-release/**`, z. B. `pre-release/staging`,
  erstellt ein GitHub-Prerelease mit ZIP und einem automatisch nummerierten Tag,
  z. B. `v1.0.0-rc.42`. Die Nummer ist die GitHub-Actions-Laufnummer.
- Ein erfolgreicher Push auf `master` erstellt ein regulaeres Release mit ZIP und
  dem Tag zur Basisversion, z. B. `v1.0.0`. Vor jedem solchen Push muss `VERSION`
  erhoeht werden: Ein bereits vorhandenes Tag fuehrt zu einem Fehler und wird nicht
  veraendert. Manuell gepushte Tags loesen keine Veroeffentlichung aus.
- Der Release-Job erstellt das Tag fuer den getesteten Commit und benoetigt dafuer
  sowie fuer das Release `contents: write`. GitHub Actions muss im Repository
  schreiben duerfen; gegebenenfalls muessen Tag-Regeln den Actions-Token zulassen.
  Falls das Tag erstellt wird, das Release aber fehlschlaegt, muss der Zustand vor
  einem erneuten Lauf manuell geprueft werden.
- Das Anlegen des GitHub-Repositories und der erstmalige Push erfolgen separat.

## Mitwirken

### Entwicklungsumgebung

1. Repository klonen und in das Verzeichnis wechseln:
   ```sh
   git clone REPOSITORY_URL
   cd easyverein-oidc-package
   ```
2. Git, Bash, Node.js und PHP ab 8.1 installieren. Die Build- und Testumgebung
   benoetigt PHP-Erweiterungen `zip`, `simplexml`, `dom`, `curl` und `openssl`.
   Fuer einen vollstaendigen Funktionstest eine separate Joomla-5- bzw.
   Joomla-6-Testinstallation und bei Bedarf einen EasyVerein-Testclient verwenden.
   Joomla 6 benoetigt PHP ab 8.3.
3. Einen Feature-Branch vom aktuellen `master` erstellen:
   ```sh
   git switch master
   git pull --ff-only
   git switch -c feature/kurze-beschreibung
   ```
   Bei einem Fork zeigt `origin` auf den eigenen Fork; den Branch mit dem
   aktuellen `master` des Projekt-Repositories synchron halten.

### Branches und Pull Requests

- Aenderungen in kurzlebigen `feature/`-Branches entwickeln und als Pull Request
  gegen `master` einreichen. Beschreibe Zweck, Benutzerwirkung und ausgefuehrte
  Tests; verweise bei Bedarf auf das zugehoerige Issue.
- `pre-release/**` ist fuer gezielte Vorabveroeffentlichungen vorgesehen: Jeder
  erfolgreiche Push auf einen solchen Branch erstellt ein oeffentliches
  GitHub-Prerelease im jeweiligen Repository. Keine experimentellen Daten oder
  Secrets dorthin pushen.
- Ein Push auf `master`, auch ein Merge, erstellt nach erfolgreicher CI ein
  stabiles Release. Dafuer muss `VERSION` eine noch nicht veroeffentlichte
  Basisversion enthalten. Ein bereits vorhandenes Tag laesst den Release-Job
  fehlschlagen. Tags werden von CI erstellt und nicht manuell als
  Veroeffentlichungsausloeser gepusht.
- Pull Requests erst nach erfolgreichen CI-Pruefungen und fachlicher Durchsicht
  zusammenfuehren. Ein Branch-Schutz mit verpflichtenden Checks und Review muss
  in den GitHub-Repository-Einstellungen eingerichtet werden; die Workflow-Datei
  allein erzwingt diese Regeln nicht.

### Anforderungen an Aenderungen

- Kleine, nachvollziehbare Aenderungen einreichen; bestehendes Verhalten und
  gespeicherte Konfigurationen bei Upgrades erhalten. Neue oder behobene
  Funktionalitaet mit gezielten Tests und bei Bedarf Dokumentation abdecken.
- Joomla 5 und 6 sowie die PHP-Versionen der CI beruecksichtigen. Bei
  Installations-, Upgrade-, Login- oder Gruppenaenderungen das gebaute Paket
  zusaetzlich in isolierten Joomla-Testinstallationen pruefen.
- Benutzertexte ueber Joomla-Sprachschluessel bereitstellen und die vorhandenen
  englischen Sprachdateien als Quelle und die Uebersetzungen sowie
  Manifest-Eintraege konsistent halten.
- Keine Zugangsdaten, Tokens, persoenlichen Daten, produktiven Claims,
  organisationsspezifischen Gruppenzuordnungen oder generierten Dateien aus
  `build/dist/` committen. Beispiele muessen als solche erkennbar sein.
- Es ist derzeit keine Lizenzdatei hinterlegt. Vor externen Beitraegen und
  Weiterverwendung muessen die Lizenzbedingungen mit dem Maintainer geklaert
  werden.

### Automatische Uebersetzungen mit DeepL

Fuer Beitraege setzen wir die automatische Uebersetzung und den installierten
pre-commit-Hook voraus. Jede beitragende Person benoetigt dafuer einen eigenen
DeepL-API-Schluessel. Diesen auf der
[DeepL-Entwicklerseite](https://www.deepl.com/de/developers) durch Registrierung
und anschliessend in der DeepL-Konsole erstellen bzw. abrufen.

Der Tarif **DeepL API Developer** ist kostenlos und umfasst aktuell insgesamt
1.000.000 zu uebersetzende Zeichen; dieses Kontingent wird nicht monatlich
erneuert. Der fruehere Tarif **DeepL API Free** ist fuer neue Abonnements nicht
mehr verfuegbar. Preise, Kontingente und Bedingungen koennen sich aendern;
massgeblich ist die [DeepL-Uebersicht der API-Pakete](https://support.deepl.com/hc/de/articles/360021200939-DeepL-API-Pakete).

Der lokale pre-commit-Hook uebersetzt neue und geaenderte englische Joomla-Texte
nach Deutsch, Italienisch, Franzoesisch und Spanisch. Er laeuft bei Commits mit
Sprachdatei-Aenderungen; technisch wird nur dann ein API-Schluessel gebraucht,
wenn neue oder geaenderte Texte uebersetzt werden muessen.
Englisch bleibt die Quelle. Bei der ersten Ausfuehrung bleiben vorhandene
deutsche Uebersetzungen erhalten; fehlende Sprachdateien und ihre
Manifest-Eintraege werden erzeugt, falls sie noch fehlen.

1. `pre-commit` installieren (z. B. mit `pipx install pre-commit`) und im
   Repository `pre-commit install` ausfuehren.
2. Den eigenen DeepL-API-Schluessel in der aktuellen Shell setzen, ohne ihn in
   eine Datei oder die Shell-History zu schreiben:
   ```sh
   read -s DEEPL_API_KEY
   export DEEPL_API_KEY
   ```
   Nach dem ersten Befehl den Schluessel eingeben und Enter druecken. Es kann
   derselbe Schluessel wie in LarpManager verwendet werden; er wird nicht aus
   dessen Konfiguration kopiert. Ein neuer Terminal-Prozess benoetigt ihn erneut.
3. Initial oder zur manuellen Pruefung ausfuehren:
   ```sh
   pre-commit run translate --all-files
   ```
4. Generierte Sprachdateien, Manifest-Eintraege und `.translation-sources.json`
   pruefen und gemeinsam mit der englischen Quelle stagen. Wenn der Hook etwas
   aendert, stoppt er den Commit absichtlich; danach erneut committen.

Nur neu hinzugefuegte oder seit dem letzten Lauf geaenderte Quelltexte werden
uebersetzt. Eine Aenderung am englischen Text ueberschreibt die zugehoerige
Uebersetzung; manuelle Korrekturen bleiben sonst erhalten. Die eingecheckte
`.translation-sources.json` speichert dafuer nur Pruefsummen der Quelltexte,
keine Zugangsdaten. Uebersetzungen und erhaltene Platzhalter fachlich pruefen.

Der Hook uebertraegt die zu uebersetzenden englischen Sprachtexte an DeepL;
deshalb duerfen Sprachdateien keine Secrets oder persoenlichen Daten enthalten.
Die Nutzung kann Kosten verursachen. PHP mit `curl`, `dom` und `simplexml` ist
erforderlich. Die automatisierten Tests verwenden einen simulierten Dienst und
benoetigen weder einen Schluessel noch Netzwerkzugriff.

### Lokale Pruefungen vor dem Pull Request

Im Repository-Verzeichnis ausfuehren:

```sh
find . -path './.git' -prune -o -path './build/dist' -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
node --check tests/group_fields_test.js
bash -n build/build_package.sh
sh -n tests/run_group_fields.sh
find . -path './.git' -prune -o -path './build/dist' -prune -o -name '*.xml' -print0 | xargs -0 -n1 php -r 'if (simplexml_load_file($argv[1]) === false) { exit(1); }' --
for file in tests/*_test.php; do php "$file" || exit 1; done
sh tests/run_group_fields.sh
bash build/build_package.sh
```

GitHub Actions wiederholt die Syntaxpruefungen und Tests mit der dokumentierten
PHP-Matrix. Die automatisierten Tests verwenden Testdoubles und ersetzen keine
Installation oder einen echten EasyVerein-Anmeldetest.

### Weitere empfohlene Qualitaetssicherung

- Branch-Schutz und verpflichtendes Review auf GitHub aktivieren.
- Joomla-5- und Joomla-6-Installations- und Upgrade-Tests in CI automatisieren,
  einschliesslich Gruppen-Erhalt und Backend-Zugang.
- End-to-End-Tests mit einem isolierten OIDC-Testanbieter und Browser-Tests fuer
  Frontend, Administratorbereich und Gruppen-Mapping ergaenzen.
- Statische PHP-Analyse, einen abgestimmten Code-Style-Check und automatisierte
  Dependency-Updates einfuehren; Versionsmatrix und Pruefungen aktuell halten.
- Sprachdateien auf vollstaendige Schluessel und Platzhalter pruefen und
  Uebersetzungen fachlich gegenlesen.

Installation in Joomla:
- Erweiterungen -> Installieren -> Paket-ZIP hochladen

### Anmeldung einrichten

Eine Kurzanleitung steht auch unter Komponenten -> EasyVerein OIDC -> Optionen
im Reiter "Einrichtung". Frontend- und Backend-Anmeldung koennen unabhaengig
voneinander eingerichtet werden.

1. Unter Komponenten -> EasyVerein OIDC -> Optionen -> OIDC Verbindung die
   OpenID-Configuration-URL, Client-ID und das Client-Secret eintragen. Die drei
   angezeigten Redirect-URIs fuer Frontend, Backend und Claim-Test exakt beim
   EasyVerein-OIDC-Client registrieren und speichern. Die Anzeige beruecksichtigt
   Unterverzeichnisse und gegebenenfalls eine aeltere gespeicherte Frontend-URI.
2. Unter Claim- und Gruppen-Mapping "Bei EasyVerein anmelden und Claims laden"
   waehlen und das Claim-Mapping pruefen. Fuer eine Gruppen-Zuordnung den
   passenden Gruppen-Claim-Pfad auswaehlen und unter "EasyVerein-Gruppen zu
   Joomla-Gruppen" die gewuenschten Zuordnungen anlegen. "Nicht verwaltete
   Joomla-Gruppen behalten" aktivieren, damit lokale Gruppen, die kein Ziel einer
   Zuordnung sind, erhalten bleiben. Unter Profil-Synchronisierung die
   Standardgruppen fuer neue Benutzer pruefen und speichern.
3. Unter System -> Plugins "Authentifizierung - EasyVerein OIDC" und
   "Benutzer - Joomla" aktivieren.
4. **Frontend, optional:** Unter System -> Site-Module ein Modul "EasyVerein OIDC
   Login" erstellen. Auf einer Position des Frontend-Templates veroeffentlichen,
   den gewuenschten Menuepunkten zuweisen und fuer Gaeste und angemeldete Benutzer
   zugaenglich machen. Button, Begruessung und Avatar lassen sich im Modul
   konfigurieren.
5. **Backend, optional:** Eine EasyVerein-Gruppe einer Joomla-Gruppe mit dem
   globalen Recht `core.login.admin` oder `core.admin` zuordnen. Unter System ->
   Administrator-Module ein Modul "EasyVerein OIDC Backend-Anmeldung" erstellen,
   auf Position `login` veroeffentlichen und fuer Gaeste zugaenglich machen.
   Beschriftung, Farben, Form, Schriftart und Schriftgroesse des Buttons lassen
   sich im Modul einstellen. Fuer reinen Backend-Login ist kein Frontend-Modul noetig.
6. Jede eingerichtete Anmeldung mit dem jeweiligen EasyVerein-Button testen.
   Das normale Joomla-Administrator-Anmeldeformular bleibt verfuegbar. Nur eine
   aktuell passende Gruppen-Zuordnung berechtigt zum EasyVerein-Backend-Login;
   lokal erhaltene Gruppen allein reichen nicht. Joomla prueft die effektiven
   Benutzerrechte anschliessend zusaetzlich. Ohne passende Backend-Gruppe wird
   beim Backend-Login kein Benutzer synchronisiert.

Weitere Hinweise:
- Die bisherige automatische Kontozuordnung per Joomla-ID, Benutzername oder E-Mail
  gilt auch im Backend. Ein verknuepftes Konto behaelt gegebenenfalls weitere lokale
  Rechte, einschliesslich Super-User-Rechten. Verlaesslichkeit und Eindeutigkeit der
  Claims, bestehende Konten und Gruppenerhalt vor der Freischaltung sorgfaeltig pruefen.
  Einen unabhaengigen lokalen Joomla-Administrator als Notfallzugang behalten.
- Backend-Login synchronisiert Benutzer, Gruppen und optional Avatar; Profil- und
  Custom-Field-Synchronisierung erfolgt weiterhin nur beim Frontend-Login. Der
  regulaere Joomla-Logout beendet die Backend-Sitzung, nicht die EasyVerein-Sitzung.
- Vor einem Upgrade die Joomla-Datenbank sichern. Die Migration uebernimmt verschachtelte
  Einstellungen nur, wenn der entsprechende flache Wert fehlt oder leer ist; bei
  Konflikten bleibt der vorhandene flache Wert aktiv. Anschliessend die Optionen pruefen.
- Der Claim-Test verwendet gespeicherte Komponentenoptionen. Ungespeicherte Aenderungen
  gehen beim Starten des Test-Logins verloren.
- In frueheren Entwicklungsstaenden begrenzte Joomla das Client-Secret-Feld auf
  99 Zeichen. Nach dem Upgrade ein laengeres Secret erneut vollstaendig eintragen
  und speichern; ein zuvor gekuerzt gespeicherter Wert wird nicht wiederhergestellt.
- Frontend und Claim-Test nutzen PKCE S256 und die gespeicherte Tokenendpoint-
  Authentifizierungsmethode. EasyVerein unterstuetzt client_secret_post und
  client_secret_basic; die zum Client passende Methode waehlen, speichern und fuer
  jeden Versuch eine neue Anmeldung starten. Bei invalid_client Client-ID, Secret
  und die Client-Einstellungen bei EasyVerein pruefen, ohne das Secret weiterzugeben.
- Wenn nach erfolgreicher Anmeldung die Warnung zur Profil-Synchronisierung erscheint,
  den Eintrag `com_easyverein_oidc profile sync failed` im PHP-Fehlerprotokoll des
  Webservers pruefen. Fuer Joomla-Profilfelder muss das Plugin Benutzer - Profil
  aktiviert sein; bei Benutzerfeldern zusaetzlich Feldstatus und Rechte pruefen.
  Keine Claim-Werte, Zugangsdaten oder Tokens aus Logs weitergeben.
- Ein neuer Claim-Test entfernt zuvor zwischengespeicherte Claim-Werte, auch wenn der
  neue Test fehlschlaegt. Claim-Werte und Tokens nicht zur Fehlersuche weitergeben.
- Wenn EasyVerein im ID-Token einen befuellten custom-Claim liefert und UserInfo
  denselben Claim als leere Zeichenfolge zurueckgibt, bleibt der ID-Token-Wert
  beim Zusammenfuehren erhalten. Andere UserInfo-Werte behalten Vorrang.
- Bestehende Benutzer werden anhand des konfigurierten externen ID-Claims, Benutzernamens
  oder der E-Mail zugeordnet. Claim-Vertrauenswuerdigkeit und Berechtigungen vor Einsatz
  pruefen; gesperrte Joomla-Benutzer werden nicht automatisch entsperrt.

Sicherheit:
- Das Modul/Komponente umgeht keine Fremdlizenzen.
- Tokens werden nur fuer den OIDC-Flow genutzt und nicht im Klartext ausgegeben.
