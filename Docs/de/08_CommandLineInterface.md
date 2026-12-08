Kommandozeilen-Schnittstelle      {#cli}
====================

[TOC]

Die Kommandozeilen-Schnittstelle von depage-cms (`bin/depage`) bietet Wartungs- und Verwaltungsaufgaben, die außerhalb der Weboberfläche ausgeführt werden können. Sie ist nützlich für:

- Aktualisieren des Datenbankschemas nach Upgrades
- Programmatische Projektverwaltung
- Starten von langlaufenden Prozessen wie dem WebSocket-Server oder Task-Runner
- Leeren von Caches und Neugenerieren von Stylesheets

## Installation

Das CLI-Tool befindet sich unter `bin/depage` im Installationsstammverzeichnis. Es benötigt PHP mit der CLI-SAPI und die im Projekt installierten Composer-Abhängigkeiten.

```bash
# vom Installationsstammverzeichnis aus
php bin/depage help
```

## Globale Optionen

Diese Optionen können mit jedem Befehl verwendet werden, vor oder nach dem Befehlsnamen:

- `--dp-path=PFAD` — Pfad zum depage-cms-Installationsstammverzeichnis. Standardmäßig wird es automatisch gesucht, ähnlich wie beim Web-Frontcontroller. Verwenden Sie dies, wenn das CLI aus einem anderen Verzeichnis als dem Docroot ausgeführt wird.
- `--conf-url=URL` — URL, die zur Auswahl des Konfigurationsabschnitts für den Befehl verwendet wird. Standardmäßig wird `/` verwendet, was dem Standardkonfigurationsabschnitt entspricht.

## Konfiguration und `--conf-url`

Die Konfiguration von depage-cms befindet sich in `conf/dpconf.php` (oder in der Datei, die über die Umgebungsvariable `DEPAGE_CONF` angegeben wird). Die Datei ist ein Array von Konfigurationsabschnitten, die nach URL-Mustern schlüsselt sind, sodass eine einzige Datei die Einstellungen für jeden Host, Unterverzeichnis und Pfad einer Installation beschreiben kann.

Bei einer eingehenden Anfrage wird der Abschnitt verwendet, der zur anfragenden URL passt. In der CLI gibt es keine Anfrage, daher wird die URL anstelle dessen aus der Option `--conf-url` entnommen. So kann einem Befehl mitgeteilt werden, welcher Konfigurationsabschnitt verwendet werden soll:

```bash
# WebSocket-Server mit der Konfiguration des Staging-Hosts starten
./bin/depage serve websocket --dp-path . --conf-url https://example.com
```

Die Muster in der Konfigurationsdatei unterstützen:

| Muster | Passt auf |
|---|---|
| `*` | alle Zeichen außer `/` |
| `**` | alle Zeichen, einschließlich `/` |
| `?` | ein einzelnes Zeichen außer `/` |

Das längste Muster gewinnt, daher überschreibt ein spezifischer Abschnitt einen allgemeinen. Beispielsweise mit der Standardkonfigurationsdatei:

- `--conf-url /` passt zum globalen Abschnitt `*`, der die Datenbank-Zugangsdaten enthält
- `--conf-url localhost/depage-cms/` passt zum spezifischeren Abschnitt `localhost/depage-cms/`, der zusätzlich die Cache- und Grafik-Einstellungen setzt

Wenn keine `--conf-url` angegeben wird, wird `/` verwendet, was mit dem `*`-Abschnitt übereinstimmt und damit der Standardkonfiguration entspricht.

## Verfügbare Befehle

### `updateschema`

Aktualisiert das Datenbankschema der Installation. Dieser Befehl sollte nach einem depage-cms-Update ausgeführt werden oder wenn Schemaänderungen erforderlich sind.

```bash
php bin/depage updateschema [Optionen]
```

**Optionen:**

- `--project=NAME` — Nur dieses Projekt anstelle aller aktualisieren
- `--xml-templates` — Auch die XML-Templates der Projekte neu schreiben (erfordert Bestätigung, außer `--yes` wird angegeben)

**Beispiele:**

```bash
# Alle Projekte aktualisieren
php bin/depage updateschema

# Nur das Projekt "myproject" aktualisieren
php bin/depage updateschema --project=myproject

# Alle Projekte aktualisieren und XML-Templates neu schreiben (ohne Bestätigung)
php bin/depage updateschema --xml-templates --yes
```

### `project`

Führt Befehle für einzelne Projekte aus. Dieser Befehl stellt Unterbefehle für gängige Projektoperationen bereit.

```bash
php bin/depage project <Unterbefehl> [Projekt] [Optionen]
```

**Unterbefehle:**

- `list` — Listet alle Projekte der Installation auf
- `info <Projekt>` — Zeigt Details zu einem bestimmten Projekt einschließlich Pfad, Sprachen und Templates
- `update <Projekt>` — Aktualisiert das Schema und synchronisiert die Dateibibliothek eines Projekts
- `css <Projekt>` — Generiert die Farbschema-Stylesheets eines Projekts neu
- `cache <Projekt>` — Leert die Transform- und XmlDb-Caches eines Projekts
- `library <Projekt>` — Synchronisiert die Dateibibliothek eines Projekts

**Optionen:**

- `--xml-templates` — Mit `update`: auch die XML-Templates neu schreiben

**Beispiele:**

```bash
# Alle Projekte auflisten
php bin/depage project list

# Informationen zu einem Projekt anzeigen
php bin/depage project info myproject

# Schema eines Projekts aktualisieren und Dateibibliothek synchronisieren
php bin/depage project update myproject

# Farbschema-Stylesheets neu generieren
php bin/depage project css myproject

# Caches für ein Projekt leeren
php bin/depage project cache myproject

# Dateibibliothek synchronisieren
php bin/depage project library myproject

# Mit XML-Template-Neuwrite aktualisieren (ohne Bestätigung)
php bin/depage project update myproject --xml-templates --yes
```

### `serve`

Startet einen der langlaufenden Prozesse von depage-cms. Diese Prozesse werden in Produktionsumgebungen typischerweise von einem Prozess-Überwachungsprogramm (wie systemd oder supervisord) verwaltet.

```bash
php bin/depage serve <Prozess> [Optionen]
```

**Prozesse:**

- `websocket` — Startet den WebSocket-Server für Echtzeit-Updates
- `taskrunner` — Führt die Warteschlangentasks aus
- `scheduler` — Plant wiederkehrende Tasks
- `all` — Führt alle drei Prozesse aus (Ausgabe wird ineinander gemischt)

**Beispiele:**

```bash
# WebSocket-Server starten
php bin/depage serve websocket

# Task-Runner starten
php bin/depage serve taskrunner

# Alle Prozesse starten
php bin/depage serve all

# Task-Runner im Überwachungsmodus starten
php bin/depage serve taskrunner --watch
```

## Ausführung aus anderen Verzeichnissen

Wenn das CLI aus einem anderen Verzeichnis als dem Installationsstammverzeichnis ausgeführt werden soll, verwenden Sie die Option `--dp-path`:

```bash
cd /ein/anderes/verzeichnis
php /pfad/zu/depage-cms/bin/depage --dp-path=/pfad/zu/depage-cms project list
```

Beide globalen Optionen können auch kombiniert werden, zum Beispiel um den WebSocket-Server mit der Konfiguration eines bestimmten Hosts zu starten:

```bash
./bin/depage serve websocket --dp-path . --conf-url https://example.com
```

## Exit-Codes

- `0` — Erfolg
- `1` — Fehler oder Fehlschlag

## Siehe auch

- [Erste Schritte](@ref get-started) — Einführung in depage-cms
- [Änderungsprotokoll](@ref changelog) — Versionshistorie und Änderungen