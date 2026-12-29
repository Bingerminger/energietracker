# Benutzer im Haushalt

**Deutsch** · [English](../en/anleitungen/benutzer.md)

[← Kompendium-Index](../README.md)

Seit **v3.2.0** kann sich jede Person im Haushalt selbst anmelden — mit
eigenem Namen, eigener Nutzungsstufe und eigener Sprache. Die Daten des
Haushalts teilen sich alle: Zähler, Stände, Verträge und Auswertungen gibt es
nur einmal. Zwei Rollen regeln, wer den Zugriff verwaltet und wer „nur“
erfasst.

Zugänge (Name und Passwort) gibt es nur **mit eingeschalteter Anmeldung**.
Ohne Anmeldung bleibt alles wie bisher: Wer die Adresse erreicht, darf alles,
und die Nutzungsstufe gilt für die ganze Installation. Die Karte „Benutzer und
Rechte“ sagt das seit v3.6.0 auch in der App und springt mit „Anmeldung
einschalten“ zur Karte „Anmeldung & Zugriff“. Seit **v3.6.0** führt die App
alle Personen zusätzlich in einem **Personenverzeichnis** mit fortlaufender
Nummer, das zur Sicherung gehört (§ 7). Seit **v3.9.0** legst du Personen auch
**ohne Anmeldung** an, unter Haushalt →
Personen ([Personen im Haushalt](#personen-im-haushalt-v390)): Sie stehen
unter „Zuständig“ an Terminen, Zählern und Verträgen zur Wahl, in jeder Stufe.
Wann sich die Anmeldung lohnt, steht in
[Sicherheit & Netzbetrieb](../betrieb/sicherheit.md#1-das-betriebsmodell-in-einem-satz).

---

## 1. Zwei Wege: Passwort oder Proxy

| Modus | Wer meldet an | Personen entstehen |
|---|---|---|
| **Anmeldung mit Passwort** | der Energietracker selbst: Name und Passwort | Wer die Installation verwaltet, legt sie unter Einstellungen → Zugang und Sicherheit an |
| **Anmeldung über vorgeschalteten Proxy** | ein Anmeldedienst davor, etwa Authelia, Authentik oder Home Assistant unter Ingress | beim ersten Besuch von selbst, unter dem Namen, den der Proxy meldet |

Einschalten: Passwort unter Einstellungen → Zugang und Sicherheit → „Anmeldung & Zugriff“
([Sicherheit § 3](../betrieb/sicherheit.md#3-anmeldung-einschalten)), Proxy
über `ET_AUTH=proxy` und `ET_TRUSTED_PROXIES`
([Sicherheit § 6](../betrieb/sicherheit.md#6-anmeldung-über-einen-vorgeschalteten-proxy)).

Die Seite **Einstellungen → Zugang und Sicherheit** gehört zu „Technik und Anbindungen“ *(v3.15.0; bis v3.14
zur Stufe „Experte“)*. Ist der Schalter „Technik und Anbindungen zeigen“ aus, fehlt sie in der Leiste; über die Adresse
`#/settings/access` öffnet sie trotzdem — mit einem Hinweis und dem Knopf, der den Schalter
einschaltet ([Nutzungsstufen § 4](../referenz/stufen.md#4-technik-und-anbindungen-v3150)).

---

## 2. Die erste Person, die verwaltet

**Mit Passwort.** Das Passwort, mit dem du die Anmeldung einschaltest, gehört
der Person **„admin“** mit der Rolle „Verwaltung“. Das gilt auch für
Installationen, die schon vor v3.2.0 ein Passwort hatten: Nach dem Update
ändert sich nichts, solange niemand weitere Personen anlegt — die Anmeldung
fragt nur nach dem Passwort.

Mit der ersten weiteren Person fragt die Anmeldung zusätzlich nach dem
**Namen**. „admin“ meldet sich dann mit dem Namen „admin“ oder mit leerem
Namensfeld und dem bisherigen Passwort an.

Lieber einen eigenen Namen? Lege dich selbst als Person mit der Rolle
„Verwaltung“ an, melde dich damit an und lösche „admin“. Danach gilt die
Anmeldung ohne Namen nicht mehr. *(v3.15.1)* Schaltest du die Anmeldung später aus und
wieder ein, gehört das neue Passwort wieder „admin“: Die App legt ihn dabei neu an, die
übrigen Personen behalten Rolle und Passwort. Verwaltet schon jemand unter dem Namen
„admin“, gilt das neue Passwort für diese Person; heißt ein Mitglied so, bekommt der neue
Zugang den Namen „admin 2“.

Steht das Passwort in der Umgebungsvariable `ET_ADMIN_PASSWORD_HASH`, gehört
es ebenfalls „admin“. Die App kann es dann nicht ändern, und „admin“ lässt
sich nicht löschen.

**Mit Proxy.** Wer als Erstes über den Proxy kommt, verwaltet; alle weiteren
sind Mitglieder. Die Rollen lassen sich danach unter Einstellungen → Zugang und Sicherheit
ändern. Eine Person „admin“ aus einem früheren Passwort-Betrieb bleibt in der
Liste, zählt im Proxy-Betrieb aber nicht als Verwaltung.

---

## 3. Personen anlegen

Nur im Modus Passwort und nur, wer die Installation verwaltet:

1. **Einstellungen → Zugang und Sicherheit → „Benutzer und Rechte“**.
2. Unter **„Person hinzufügen“**:
   - **Name** — bis 40 Zeichen. Beim Anmelden zählt Groß- und
     Kleinschreibung nicht; zwei Personen mit demselben Namen gibt es nicht —
     seit v3.6.0 über alle Personen, auch die ohne Zugang (gelöschte zählen
     nicht). Trägt eine Person ohne Zugang den Namen, übernimmt der neue Zugang
     sie (s. u.).
   - **Neues Passwort** — mindestens 8 Zeichen.
   - **Rolle** — „Mitglied“ (vorgewählt) oder „Verwaltung“.
3. **„Hinzufügen“.** Die App meldet „… kann sich jetzt anmelden.“

Die Tabelle darüber zeigt alle Personen mit ihrer Rolle; „(du)“ markiert dich
selbst, **„Nr. …“** ist ihre fortlaufende Nummer *(v3.6.0)*. Die Rolle änderst
du direkt in der Auswahl der Zeile. **„Umbenennen“** *(v3.6.0)* ändert den Namen
— bei Zugängen mit Passwort meldet sich die Person danach mit dem neuen Namen
an. Offene Termine zeigen den neuen Namen, Erledigtes behält den alten. Ein
Name, den schon jemand trägt (auch eine Person ohne Zugang), wird abgelehnt.
Zugänge über einen Proxy haben keinen Knopf: Ihren Namen meldet der Proxy.

**Anmelden:** Der Anmeldebildschirm fragt nach „Name“ und „Passwort“. Jeder
Browser bleibt danach 30 Tage angemeldet; „Abmelden“ steht in der Kopfleiste.

### Personen löschen

**Nur wer verwaltet**, sieht „Person löschen“ in der Zeile; Mitglieder sehen
unter Einstellungen → Zugang und Sicherheit nur den Hinweis, dass das die Verwaltung
erledigt. Über die API antwortet die App einem Mitglied mit **403**
(`errors.auth.adminOnly`). Die eigene Person löscht eine andere Person, die
verwaltet.

Die Person kann sich danach nicht mehr anmelden, ihre Sitzungen enden sofort;
die Daten des Haushalts bleiben. Seit **v3.6.0** gilt außerdem:

- **Offene Termine gehen an dich**, die Person, die löscht — auch Termine mit
  einem freien Namen, der ihrem gleicht. Der Dialog sagt vorher, wie viele es
  sind und an wen sie gehen.
- *(v3.7.0)* **Zähler und Verträge**, für die sie zuständig war, gehen
  ebenso an dich; der Dialog nennt ihre Zahl
  ([Zuständig an Zählern und Verträgen](hinweise-erledigen.md#zähler-und-verträge-v370)).
  Ohne Anmeldung bleibt die Person dort mit „(gelöscht)“ stehen, mit dem
  Haken „ehemalige Person“ steht „ehemalige Person“ da.
- **Erledigtes behält ihren Namen** mit dem Zusatz **„(gelöscht)“** — im
  Verlauf, an erledigten Terminen, in der CSV-Datei und im Kalender. Der Name
  steht so da, wie er beim Erledigen hieß. Der Dialog nennt die Zahl der
  Einträge.
- Mit dem Haken **„ehemalige Person“** (vorgewählt: nein) ersetzt die App den
  Namen bei Erledigtem stattdessen ganz
  ([Hinweise erledigen](hinweise-erledigen.md#5-aufbewahrung-leeren-datenschutz)).
- **Die Nummer bleibt vergeben.** Das Personenverzeichnis zählt weiter: Die
  nächste Person bekommt die nächste Nummer, nie die einer gelöschten. Wer
  später mit demselben Namen angelegt wird, ist eine neue Person.
- Eine gelöschte Person lässt sich keinem Termin, Zähler oder Vertrag mehr
  zuweisen und steht nicht mehr zur Wahl.

Im Proxy-Betrieb sperrt Löschen niemanden aus: Kommt die Person wieder über
den Proxy, legt die App sie neu an (mit neuer Nummer) — aussperren muss dort
der Proxy. Löscht ein API-Schlüssel, übernimmt niemand: Offene Termine, Zähler
und Verträge bleiben dann mit „(gelöscht)“ stehen, bis jemand sie neu zuweist.

### Personen im Haushalt *(v3.9.0)*

Wer Termine, Zähler oder Verträge einer Person zuweisen will, braucht dafür
keine Anmeldung. Die Karte **Haushalt →
Personen** steht in jeder Stufe:

1. Unter **„Neue Person“** den Namen eintragen (bis 40 Zeichen, nicht doppelt,
   wie bei einem Zugang).
2. **„Hinzufügen“.** Die App meldet „… steht jetzt unter „Zuständig“ zur Wahl.“
   Die Person bekommt die nächste Nummer.

Die Liste zeigt alle Personen mit Nummer. **„Umbenennen“** und **„Person
löschen“** gelten für Personen ohne Zugang, mit denselben Regeln und demselben
Dialog wie unter Zugriff (unten). Personen mit Zugang stehen mit dem Vermerk
**„mit Zugang“** in der Liste; ihr Name, ihre Rolle und ihr Passwort bleiben
unter Einstellungen → Zugang und Sicherheit. Anlegen, umbenennen und löschen darf, wer
verwaltet; ohne Anmeldung jede Person, die die Adresse erreicht. Mitglieder
sehen nur die Namen.

Anmelden kann sich eine so angelegte Person nicht. Bekommt sie später unter
Zugriff einen Zugang mit demselben Namen, übernimmt der Zugang ihre ID und
Nummer, ihre Termine und Zuständigkeiten bleiben bei ihr.

### Personen ohne Zugang

Personen aus Haushalt & Gebäude *(v3.9.0)*, einer Sicherung oder einem
Beispielhaushalt haben keinen Zugang. Sie stehen im Personenverzeichnis, aber
nicht in `auth.json`. Die Tabelle unter Zugriff zeigt sie mit Nummer und dem
Vermerk **„ohne Zugang“**. Löschen geht wie oben, mit derselben Übergabe und
demselben Dialog („Die Person steht danach nicht mehr zur Wahl“).

**Name und Rolle ändern** (seit v3.6.0, nur wer verwaltet): Die Rolle stellst
du in der Auswahl der Zeile um, den Namen mit **„Umbenennen“**. Der Name folgt
denselben Regeln wie bei einem Zugang (höchstens 40 Zeichen, nicht doppelt —
auch nicht zum Namen eines Zugangs). Offene Termine der Person zeigen danach
den neuen Namen; erledigte Termine und der Verlauf behalten den Namen, den die
Person beim Erledigen hatte. Die Rolle wirkt erst, wenn die Person einen Zugang
bekommt; „Zugang anlegen“ übernimmt sie. Ein Mitglied bekommt wie beim Löschen
`403`.

**„Zugang anlegen“** (nur im Modus Passwort) trägt Name und Rolle unter
„Person hinzufügen“ ein; mit einem Passwort wird daraus ein Zugang, der ID und
Nummer der Person übernimmt — ihre Termine und Einträge im Verlauf gehören
dann ihr.

**Ohne Anmeldung** stehen die Personen seit v3.9.0 nur unter Haushalt &
Gebäude. Die Karte „Benutzer und Rechte“ unter Zugriff sagt dann, dass Zugänge
erst mit der Anmeldung entstehen, und führt mit „Zu den Personen“ zur Karte
„Personen im Haushalt“. Bedienen darf sie jede Person, die die Adresse
erreicht, wie alle Einstellungen ohne Anmeldung. Weil niemand angemeldet ist,
übernimmt beim Löschen niemand: Offene Termine bleiben mit „(gelöscht)“
stehen, bis jemand sie neu zuweist; der Dialog sagt es vorher.

---

## 4. Verwaltung und Mitglied

| | Verwaltung | Mitglied |
|---|---|---|
| Zählerstände, Lieferungen, Verträge, Rechnungen, Termine, Temperaturen erfassen und ändern | ✓ | ✓ |
| alle Daten ansehen, Jahresbericht, CSV-Export, Sicherung herunterladen | ✓ | ✓ |
| Einstellungen des Haushalts (Wohnfläche, Heizgrenze, Rechenparameter …) | ✓ | ✓ |
| eigene Nutzungsstufe und eigener Schalter „Technik und Anbindungen zeigen“ *(v3.15.0)*, eigene Sprache, eigenes Passwort | ✓ | ✓ |
| Hinweise abhaken, Rückgängig, Notiz im Verlauf *(v3.4.0)* | ✓ | ✓ |
| Verlauf leeren, Aufbewahrung des Verlaufs *(v3.4.0)* | ✓ | — |
| Personen anlegen, Rollen ändern, Passwörter neu setzen, Personen löschen | ✓ | — |
| Anmeldung ein- und ausschalten, API-Schlüssel, Home-Assistant-Token | ✓ | — |
| Sicherung einspielen und danach „Wieder in Betrieb“ abschließen *(v3.14.0)*, gespeicherte Sicherung einspielen oder löschen, Beispielhaushalt laden | ✓ | — |
| Umzug aus einer anderen App (Zähler und Stände aus einer Datei übernehmen) | ✓ | — |
| Haushalt einrichten (je gewählter Verbrauchsart ein Zähler; die Antworten des Einrichtungsassistenten), neu anfangen, Beispielhaushalt verlassen, Zähler samt Daten löschen *(v3.14.0)*; Verbrauchsarten wählen, Zähler anlegen, auch über „Messkonzept einrichten“ und „Haushalt aus Dokumenten“ (die Vorschau sehen alle) *(v3.15.0)* | ✓ | — |
| Adressen im Netz: Einbetten, Texterkennung, evcc; erlaubte Hostnamen *(v3.4.0)* | ✓ | — |
| Auslesen im Posteingang: lokal oder in der Cloud, überwachter Ordner *(v3.7.0)*; Schnittstelle, Modelle und Zeitlimits *(v3.13.0)* | ✓ | — |
| Benachrichtigungen an Home Assistant: einschalten, Ziel, Testnachricht *(v3.9.0)*; Ereignisse und Uhrzeit *(v3.13.0)* | ✓ | — |
| Sicherheit im Heimnetz: eigenes Stammzertifikat, Zertifikat nicht prüfen *(v3.10.0)* | ✓ | — |
| KI-Schnittstelle: einschalten, Kennnummern und Originale freigeben, Übernahme nur in der App bestätigen, Protokoll und offene Vorschläge *(v3.12.0)* | ✓ | — |
| Vorgabe für alle: Sprache, Land, Währung, Zeitzone *(v3.12.0)* | ✓ | — |
| Hinweis auf neue Versionen, Standort und automatischer Wetterabgleich *(v3.12.0)*; Wetterabgleich von Hand *(v3.15.0)* | ✓ | — |
| Speicher für Belege (Obergrenze) *(v3.13.0)* | ✓ | — |
| Posteingang ausblenden (für den ganzen Haushalt) *(v3.15.0)* | ✓ | — |
| Angaben für Briefe (Absender, Lieferanschrift) unter Haushalt → Gebäude | ✓ | ✓ (nicht mehr, sobald „Nur Verwalter ändern diese Angaben“ an ist, *v3.13.0*) |
| der Schalter „Nur Verwalter ändern diese Angaben“ *(v3.13.0)* | ✓ | — |

Einspielen, Laden und Neu anfangen ersetzen alle Daten; die Adressen lassen den Server mit
anderen Rechnern sprechen. Auslesen in der Cloud, Benachrichtigungen und die
KI-Schnittstelle geben Daten nach außen; Vorgabe, Standort und Speicher gelten
für den ganzen Haushalt. Darum bleiben sie der Verwaltung vorbehalten.
Versucht ein Mitglied es trotzdem, antwortet die App mit „Das darf nur, wer
die Installation verwaltet.“ Unter Einstellungen → Zugang und Sicherheit sehen Mitglieder
nur den Hinweis, wer den Zugriff verwaltet. **Unter Verbindungen** *(v3.13.0)* fehlen
für Mitglieder die Knöpfe für den Home-Assistant-Token und die Felder für evcc und die
Sicherheit im Heimnetz; dort steht, dass die Verwaltung sie einrichtet.

**Mindestens eine Person verwaltet.** Die letzte Person mit der Rolle
„Verwaltung“ lässt sich weder zum Mitglied machen noch löschen.

**API-Schlüssel gehören zu keiner Person.** Ein Schlüssel mit der
Berechtigung „Verwalten“ darf alles, was die Verwaltung darf; „Lesen“ darf nur
abrufen ([Sicherheit § 5](../betrieb/sicherheit.md#5-api-schlüssel-für-skripte)).

---

## 5. Passwort vergessen

**Eine Person, die verwaltet, setzt es neu:** Einstellungen → Zugang und Sicherheit →
„Benutzer und Rechte“ → „Passwort neu setzen“ in der Zeile → neues Passwort
(mindestens 8 Zeichen) → „Speichern“. Bei „admin“ ändert das das Passwort der
Anmeldung ohne Namen. Personen aus dem Proxy-Betrieb haben hier kein
Passwort; sie ändern es beim Anmeldedienst.

Ein neues Passwort meldet die Person auf allen Geräten ab — wer ein Gerät
verloren hat, ist damit sicher wieder draußen. Die anderen Personen bleiben
angemeldet.

**Vergisst die einzige Person, die verwaltet, ihr Passwort,** hilft nur der
Server:

1. In `data/auth.json` den Wert von `"mode"` auf `"off"` setzen (im Docker-
   Container geht es auch mit `ET_AUTH=off`). Die App ist dann ohne
   Anmeldung erreichbar — mit allen Rechten.
2. Die Kennung der Person nachsehen und ihr Passwort neu setzen:

   ```bash
   curl https://energie.example.org/api.php/api/users
   curl -X PATCH -H "Content-Type: application/json" \
     -d '{"password": "neues-passwort"}' \
     https://energie.example.org/api.php/api/users/u_1a2b3c4d
   ```

3. `"mode"` wieder auf `"password"` setzen (bzw. `ET_AUTH=off` entfernen).

**Kürzer** *(v3.15.1)*: nach Schritt 1 unter Einstellungen → Zugang und Sicherheit ein
neues Passwort eintragen und **„Anmeldung einschalten“**. Es gehört „admin“, auch wenn du
ihn gelöscht hattest; die Personen darunter setzt du danach als „admin“ neu. Mit
`ET_AUTH=off` fehlt dieses Formular, dort geht dasselbe so, danach die Variable entfernen:

```bash
curl -X POST -H "Content-Type: application/json" \
  -d '{"password": "neues-passwort"}' \
  https://energie.example.org/api.php/api/session/password
```

---

## 6. Eigenes Konto: Passwort, Stufe, Sprache

Jede Person stellt unter **Einstellungen → Für dich** selbst ein:

- **Passwort** — Karte „Mein Konto: …“ mit der eigenen Rolle: „Bisheriges
  Passwort“ und „Neues Passwort“ eintragen → „Passwort ändern“. Dieser
  Browser bleibt angemeldet, deine anderen Geräte melden sich neu an. Im Proxy-Betrieb steht dort der Hinweis, das
  Passwort beim vorgeschalteten Dienst zu ändern.
- **Nutzungsstufe** — Karte „Nutzungsstufe und Einrichtung“ oder die Auswahl
  in der Kopfleiste. Mit Anmeldung ist es deine Stufe auf allen deinen
  Geräten („Gilt für dich (…) auf allen Geräten.“); die Stufe der
  Installation bleibt, wie sie ist.
- **Sprache** — „Deine Sprache“ in der Karte „Sprache & Land“. Mit
  Anmeldung wird daraus deine Sprache auf allen deinen Geräten. Die
  „Sprache, Vorgabe für alle“ gilt weiter für Jahresbericht,
  CSV-Dateien, Home Assistant und alle, die keine eigene gewählt haben.

Wer keine eigene Stufe oder Sprache gewählt hat, sieht die der Installation.

---

## 7. Was nicht in der Sicherung ist

Zugänge, Passwort-Hashes und die eigenen Einstellungen jeder Person stehen in
`data/auth.json` — wie Passwort, API-Schlüssel und Home-Assistant-Token.
Diese Datei gehört **nicht** zur Sicherung und nicht zu den gespeicherten Sicherungen:

- Eine Sicherung einspielen ändert keine Zugänge: Wer sich anmelden konnte, kann
  es weiter.
- Nach einem Umzug mit einer Sicherung richtest du Anmeldung und Zugänge neu
  ein. Wer das ganze Datenverzeichnis umzieht (etwa das Docker-Volume), nimmt
  sie mit.
- Die Benutzer brauchen keinen Schemaschritt; die Nutzdaten bleiben, wie sie
  sind.

*(v3.6.0)* Das **Personenverzeichnis** `data/people.json` gehört dagegen zur
Sicherung (Topf `people`): je Person Nummer, Name, Rolle und — bei gelöschten —
wann und von wem gelöscht, ohne Passwörter. Bestehende Personen bekommen ihre
Nummer beim ersten Lesen nach dem Update, in der Reihenfolge, in der sie
angelegt wurden. Eine Sicherung bringt ihr Verzeichnis mit; der Zähler geht dabei
nicht zurück. Nach einem Umzug stehen die Personen aus der Sicherung unter
„Zuständig“ zur Wahl und unter Zugriff mit „ohne Zugang“; legst du einen
Zugang mit demselben Namen an (oder „Zugang anlegen“), übernimmt er die Person
(ID und Nummer), und ihre Termine und Einträge im Verlauf gehören wieder zu
ihr ([Personen ohne Zugang](#personen-ohne-zugang)).
- *(v3.4.0)* Der **Verlauf** erledigter Hinweise gehört dagegen zur Sicherung —
  und mit ihm die Namen der Personen, die etwas erledigt haben, als
  Momentaufnahme. Wer eine Sicherung weitergibt, gibt sie mit.

---

## 8. Wenn etwas nicht klappt

| Meldung | Ursache und Lösung |
|---|---|
| „Das darf nur, wer die Installation verwaltet.“ | Ein Mitglied hat eine Aufgabe der Verwaltung versucht (Tabelle in § 4). Eine Person, die verwaltet, erledigt es — oder ändert die Rolle. |
| „Mindestens eine Person muss die Installation verwalten.“ | Die letzte Person mit „Verwaltung“ sollte Mitglied werden oder gelöscht werden. Erst eine zweite Person zur Verwaltung machen. |
| „Die eigene Person lässt sich nicht löschen — …“ | Eine andere Person, die verwaltet, löscht dich. |
| „Diesen Namen gibt es schon.“ | Namen sind eindeutig, ohne Rücksicht auf Groß- und Kleinschreibung. |
| „Der Name darf nicht leer sein und höchstens 40 Zeichen haben.“ | Namen kürzen oder ausfüllen. |
| „Das Passwort braucht mindestens 8 Zeichen.“ | Längeres Passwort wählen. |
| „Die Rolle muss „Verwaltung“ oder „Mitglied“ sein (API: admin, member).“ | Über die API eine andere Rolle geschickt. |
| „Diese Person gibt es nicht mehr.“ | Jemand hat sie inzwischen gelöscht. Seite neu laden. |
| „Passwort falsch.“ | Name oder Passwort stimmen nicht — die App sagt bewusst nicht, welches. |
| „Zu viele Fehlversuche. Bitte 5 Minuten warten.“ | Die Sperre gilt **je Gerät**: Fünf Fehlversuche in 15 Minuten sperren die Anmeldung von diesem Gerät für 5 Minuten. **Von einem anderen Gerät geht es sofort.** Zehn Fehlversuche für denselben Namen sperren diesen Namen, hundert insgesamt alle. Hinter einem Reverse-Proxy zählt das Gerät nur, wenn der Proxy in `ET_TRUSTED_PROXIES` steht; sonst teilen sich alle Geräte eine Sperre ([Fehlersuche](../betrieb/fehlersuche.md)). |
| „Bei Anmeldung über den vorgeschalteten Dienst wird das Passwort dort geändert.“ | Im Proxy-Betrieb kennt die App kein Passwort. |
| „Das Passwort ist über die Umgebung (ET_ADMIN_PASSWORD_HASH) festgelegt und lässt sich hier nicht ändern.“ | Das Passwort von „admin“ steht in der Umgebung; dort ändern. „admin“ lässt sich dann auch nicht löschen. |
| „Ohne Anmeldung gibt es keine eigenen Einstellungen. Die Stufe gilt dann für die ganze Installation.“ | Eigene Einstellungen über die API ohne Anmeldung (etwa mit einem API-Schlüssel). |

---

## 9. Über die API

```text
GET    /api/session               mode, authenticated, … und named_login, user, role
POST   /api/session               anmelden {name?, password}
PATCH  /api/session/me            eigene Einstellungen {ui_level?, language?} — null = wie die Installation
POST   /api/session/me/password   eigenes Passwort {current, password}
GET    /api/users                 Personen (nur Verwaltung), seit v3.6.0 mit Nummer `no` und
                                  `has_account` (Personen ohne Zugang: `false`, `source: "none"`)
POST   /api/users                 {name, password, role: admin|member}; v3.9.0: {name, role?,
                                  has_account: false} legt eine Person ohne Zugang an (201)
PATCH  /api/users/{id}            {name?, role?, password?}; v3.6.0 auch für Personen ohne Zugang
                                  ({name?, role?}; ein Passwort: 400 errors.users.noAccountPassword)
GET    /api/users/{id}/handover   (v3.6.0) vor dem Löschen: {person, to, open, done};
                                  v3.7.0 dazu meters, contracts
DELETE /api/users/{id}            ?anonymize_activity=1 — Name im Verlauf ersetzen (v3.4.0);
                                  v3.6.0: handed_over, handed_over_to, kept;
                                  v3.7.0: records_handed_over, records_kept (Zähler und Verträge)
GET    /api/people                (v3.5.0) ID und Name für „Zuständig“; v3.6.0 aus dem Verzeichnis
```

`named_login` ist `true`, sobald die Anmeldung nach dem Namen fragt. Statuscodes
und Fehlercodes (`errors.users.*`, `errors.auth.adminOnly`):
[API-Referenz](../referenz/api.md).

---

[← Kompendium-Index](../README.md)
