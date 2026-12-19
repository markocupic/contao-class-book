# Contao Class Book

Digitales Unterrichtsbuch für Lehrpersonen als Extension für das [Contao CMS](https://contao.org).

![Wochenansicht von ClassBook: Stundenplan von Montag bis Freitag, jede Lektion als Karte mit Fachkürzel und Einträgen, oben rechts die wichtigen Termine](docs/img/week-view.png)

> **Status:** In Entwicklung. Noch nicht einsatzbereit, es gibt noch keine Releases.

## Geplanter Funktionsumfang

- Frontend-Applikation, nur für angemeldete Mitglieder
- Schuljahr, Ferien und Lektionsraster
- Fächer, Stammklassen und Lerngruppen
- Schülerinnen und Schüler (nur Name, Geburtsdatum, Geschlecht, eine Stammklasse, beliebig viele Lerngruppen)
- Klassenräume mit Pulten zeichnen, Sitzordnung losen oder von Hand setzen, speichern und drucken
- Stundenplan mit Fach und Lerngruppe pro Lektion
- Wochen- und Tagesansicht des Stundenplans
- Einträge direkt im Stundenplanraster: Notizen, Termine, Unterrichtsbemerkungen, Hausaufgaben
- Einträge an eine Lektion oder nur an einen Tag (mit optionaler Uhrzeit) binden
- Einträge als erledigt markieren
- Box «Wichtige Termine» mit einstellbarem «Sichtbar ab» und Geburtstags-Reminder

Nicht vorgesehen sind Absenzen und Noten.

## Voraussetzungen

- Contao ^5.7 oder ^6.0
- PHP ^8.3 (Contao 6 verlangt PHP ^8.4)

Die automatischen Tests laufen mit Contao 5.7 und mit Contao 6.0.

Umstieg von Contao 5.7 auf 6.0: vor dem Update unter 5.7 noch einmal `contao:migrate`
ausführen, nach dem Update wieder. Contao dekodiert dabei die gespeicherten Texte, auch die
von ClassBook.

## Entwicklung

Spezifikation, Datenmodell, Etappen und Konventionen stehen in [CLAUDE.md](CLAUDE.md).

```bash
# Assets bauen (Ergebnis in public/ wird committet)
npm install
npm run build

# Unit-Tests
composer unit-tests

# Coding Standard
cd tools/ecs && composer update && cd ../..
composer cs-fixer
```

## Einrichtung

1. Nach der Installation und nach jedem Update `contao:migrate` ausführen.
2. In einem Artikel das Inhaltselement «ClassBook» anlegen (Kategorie «Verschiedenes»).
3. Die Seite nicht schützen: Ohne Anmeldung zeigt das Element sein eigenes Login-Formular
   (mit Zwei-Faktor-Code, falls aktiviert). Die Zwei-Faktor-Authentifizierung richtet man in
   ClassBook unter Einstellungen → Profileinstellungen ein.
4. Optional «Registrierung erlauben» am Inhaltselement einschalten: Lehrpersonen registrieren
   sich selbst und aktivieren ihr Konto über einen Link per E-Mail. «Erlaubte E-Mail-Domains»
   schränkt die Registrierung ein (z. B. `schule-ettiswil.ch, schule-grosswangen.ch`), leer
   dürfen sich alle registrieren.
5. Im Inhaltselement unter «Betreiber» Name und Adresse, Kontakt-E-Mail und Hosting eintragen.
   Die Angaben erscheinen im Impressum, in den Nutzungsbedingungen und in der
   Datenschutzerklärung (Links unter dem Login und im Footer der App). Die Texte liegen als
   Templates unter `contao/templates/twig/legal/` und lassen sich in der Installation
   überschreiben. Sie sind ein Entwurf für die Schweiz und ersetzen keine Rechtsberatung.
6. Optional einen Ordner für Profilbilder in `config/config.yaml` festlegen, relativ zum
   Upload-Pfad von Contao (`contao.upload_path`, in der Regel `files`):

   ```yaml
   markocupic_contao_class_book:
       avatar_folder: 'class-book/avatars'
   ```

   Dann können Lehrpersonen unter Einstellungen → Profileinstellungen ein Profilbild
   hochladen, das anstelle des Benutzersymbols erscheint. Es liegt in diesem Ordner als
   `user_<ID>.<Endung>`; am Mitglied steht wie bei jedem Dateifeld von Contao die UUID der
   Datei. Der Ordner sollte **nicht öffentlich** sein: Die App liefert das Bild selbst aus,
   und die Dateinamen lassen sich erraten. Ohne Ordner gibt es keine Profilbilder. Nach dem
   Ändern der Konfiguration den Cache leeren.

## Vorlagen

Lehrpersonen können das Lektionsraster, den Ferienplan und die Fächer aus einer Vorlage
übernehmen (Einstellungen → Liste → «Vorlage importieren»). Der Import ergänzt die Liste: Was
schon erfasst ist, bleibt unverändert und wird übersprungen.

Das Bundle bringt Vorlagen mit (`config/templates/`). Eigene Vorlagen liegen in einem Ordner
der Installation, den man in `config/config.yaml` anmeldet:

```yaml
markocupic_contao_class_book:
    template_paths:
        - '%kernel.project_dir%/config/class-book'
```

Eine Vorlage ist eine YAML-Datei. Der Dateiname (Kleinbuchstaben, Ziffern, `-`, `_`) ist ihre
Kennung; eine eigene Datei mit dem Namen einer mitgelieferten ersetzt diese.

```yaml
resource: period            # period, holiday oder subject
title: 'Sekundarschule Musterdorf'
description: 'Lektionen à 45 Minuten'   # optional
records:
    - { number: 1, startTime: '07:30', endTime: '08:15' }
    - { number: 2, startTime: '08:20', endTime: '09:05', details: 'Mittag' }
```

| `resource` | Felder eines Datensatzes | Als vorhanden gilt |
|---|---|---|
| `period` | `number`, `startTime`, `endTime` (`HH:MM`), `details` (optional) | dieselbe Lektionsnummer |
| `holiday` | `title`, `startDate`, `endDate` (`YYYY-MM-DD`) | dieselbe Bezeichnung mit demselben Beginn |
| `subject` | `title`, `shortTitle`, `color` (einer der 12 Töne der Palette, z. B. `'#2563eb'`) | dasselbe Kürzel |

Nach dem Ändern der Konfiguration oder dem Anlegen des Ordners den Cache leeren. Eine Datei,
die sich nicht lesen lässt, wird nicht angeboten; ist ein Datensatz ungültig, wird aus dieser
Vorlage nichts importiert.

## Content Security Policy

Mit einer Content Security Policy braucht die Seite mit ClassBook neben `'self'` nur
`'unsafe-eval'` für Scripts:

```
default-src 'self'; script-src 'self' 'unsafe-eval'; object-src 'none'; base-uri 'self'; form-action 'self'
```

- `'unsafe-eval'`: Vue kompiliert das Template im Browser. Das ist Absicht: So lässt sich
  das Template wie jedes Contao-Template in der Installation überschreiben.
- Scripts, Stylesheet, Schrift und Icons liegen im Bundle, die API auf derselben Domain. Es
  werden keine fremden Server angesprochen, und es gibt keine Inline-Styles.
- Das eine Inline-Script im Standalone-Modus verwendet den Nonce von Contao.
- Ältere Browser (Safari vor 16.4, Firefox vor 101) drucken die Sitzordnung mit dieser
  Policy im Standardformat statt in A4 hoch.

Am besten zuerst im Meldemodus (Report-Only) einschalten und alle Ansichten durchklicken.

## Lizenz

MIT, siehe [LICENSE](LICENSE).

## Icons

Die Icons stammen aus [Font Awesome Free](https://fontawesome.com) (Lizenz der Icons: [CC BY 4.0](https://fontawesome.com/license/free)). Es werden nur die Pfade einzelner Icons übernommen (`npm run icons`), Font Awesome selbst wird nicht eingebunden.
