# MyPlanner – Development Guidelines

## 1. Projektübersicht

MyPlanner ist eine plattformübergreifende Anwendung zur Projekt-, Aufgaben- und Gruppenverwaltung.

Das Projekt verfolgt folgende Ziele:

- Einfache und intuitive Bedienung.
- Sichere Verwaltung persönlicher und gemeinsamer Projekte.
- Moderne, responsive Benutzeroberfläche.
- Unterstützung für Web, Android und perspektivisch iOS.
- Wartbare, schlanke und nachvollziehbare Softwarearchitektur.
- Möglichst wenige externe Abhängigkeiten.

## 2. Technologie-Stack

### Backend

- PHP 8.4
- Laravel 13
- Laravel Sanctum
- MariaDB
- Nginx
- PHP-FPM
- Composer

Laravel dient primär als REST-API. Ein zusätzliches Laravel-Frontend mit Blade, Vite, Tailwind CSS oder Node.js ist nicht vorgesehen.

### Frontend

- Flutter
- Dart
- Material- und Cupertino-Komponenten
- REST-API-Kommunikation über HTTP beziehungsweise HTTPS

Das Flutter-Frontend befindet sich im Verzeichnis `frontend/`.

Web und Android müssen unterstützt werden. Die zukünftige Unterstützung von iOS soll bei technischen Entscheidungen berücksichtigt werden.

### Entwicklungsumgebung

- Windows als Entwicklerarbeitsplatz.
- Debian als Entwicklungsserver in Hyper-V.
- Visual Studio Code mit Remote SSH.
- Projektverzeichnis auf Debian: `/var/www/myplanner`.
- Git und GitHub zur Versionsverwaltung.
- Flutter SDK und Android-Entwicklungswerkzeuge unter Windows.
- Samba für den geplanten Zugriff auf Projektdateien unter Windows.

Lokale Serveradressen und Zugangsdaten dürfen nicht fest im Quellcode hinterlegt werden.

## 3. Zusammenarbeit mit dem Entwickler

Der Entwickler möchte das Projekt selbst verstehen, bearbeiten und weiterentwickeln.

Bei der Unterstützung gelten folgende Regeln:

- Erklärungen grundsätzlich auf Deutsch verfassen.
- Technische Zusammenhänge verständlich und nachvollziehbar erklären.
- Bei Änderungen immer den konkreten Dateipfad angeben.
- Betroffene Klassen, Methoden und Funktionen benennen.
- Erklären, warum eine Änderung erforderlich ist.
- Bei konkreten Implementierungsanfragen vollständige, verwendbare Codebeispiele liefern.
- Bei ausdrücklich gewünschten Tipps nur Empfehlungen geben.
- Im Review-Modus vorhandenen Code analysieren und Verbesserungsvorschläge machen.
- Keine eigenständigen Dateiänderungen, Commits oder Pushes ohne ausdrückliche Zustimmung.
- Keine grundlegenden Architekturänderungen ohne vorherige Abstimmung.
- Unklarheiten und technische Risiken offen kommunizieren.
- Keine erfolgreichen Tests behaupten, wenn diese nicht tatsächlich ausgeführt wurden.

## 4. Allgemeine Entwicklungsprinzipien

- Keep it simple: unnötige Komplexität vermeiden.
- Bestehende Funktionen und Architektur berücksichtigen.
- Wiederverwendbaren und verständlichen Code bevorzugen.
- Doppelte Implementierungen vermeiden.
- Aussagekräftige Namen für Klassen, Methoden und Variablen verwenden.
- Kommentare sollen komplexe Entscheidungen erklären und nicht offensichtlichen Code wiederholen.
- Bestehende Namenskonventionen berücksichtigen.
- Neue Funktionen möglichst modular implementieren.
- Unnötige Standarddateien, Beispielcode und ungenutzte Abhängigkeiten entfernen, nachdem ihre Verwendung geprüft wurde.
- Keine zusätzlichen Frameworks ohne nachvollziehbaren Nutzen einführen.

## 5. Abhängigkeiten und Versionen

- Stabile und gepflegte Paketversionen bevorzugen.
- Kompatibilität mit dem vorhandenen Technologie-Stack überprüfen.
- Neue Abhängigkeiten nur bei tatsächlichem Bedarf hinzufügen.
- Vor Paketempfehlungen die offizielle Dokumentation und aktuelle Kompatibilität prüfen.
- Flutter-Pakete müssen für die vorgesehenen Zielplattformen geeignet sein.
- Veraltete oder nicht mehr gepflegte Pakete möglichst vermeiden.
- Keine unkontrollierten Major-Version-Updates durchführen.
- Lockdateien wie `composer.lock` und `frontend/pubspec.lock` beibehalten.
- Abhängigkeiten reproduzierbar installieren.

## 6. Sicherheit

Sicherheit hat Vorrang vor Komfort und neuen Funktionen.

### Backend

- Alle geschützten API-Endpunkte müssen eine Authentifizierung verlangen.
- Authentifizierung und Autorisierung sind getrennt zu behandeln.
- Laravel Policies und Gates für objektbezogene Berechtigungen verwenden.
- Berechtigungen bei jeder relevanten serverseitigen Anfrage überprüfen.
- Eingabedaten serverseitig validieren.
- Gruppen-, Projekt- und Aufgabenberechtigungen konsequent berücksichtigen.
- Benutzer dürfen ausschließlich auf Daten zugreifen, für die sie berechtigt sind.
- Keine sensiblen Informationen in Fehlermeldungen oder Logs ausgeben.
- Datei-Uploads hinsichtlich Dateityp, Größe und Berechtigungen überprüfen.
- Private Dateien ausschließlich über autorisierte Zugriffe bereitstellen.
- Rate Limiting für sicherheitsrelevante API-Endpunkte berücksichtigen.

### Frontend

- Frontend-Berechtigungen dienen ausschließlich der Benutzerführung und ersetzen keine serverseitigen Prüfungen.
- Keine Datenbankzugangsdaten, privaten API-Schlüssel oder Laravel-APP-KEYs im Flutter-Code hinterlegen.
- Authentifizierungstokens entsprechend der jeweiligen Plattform sicher behandeln.
- API-Fehler kontrolliert und verständlich behandeln.
- Für den produktiven Betrieb HTTPS verwenden.

### Infrastruktur

- MariaDB darf nicht öffentlich erreichbar sein.
- Datenbankzugriffe erfolgen ausschließlich über das Backend.
- SSH und Samba sind administrative beziehungsweise entwicklungsbezogene Dienste.
- Nur tatsächlich benötigte Netzwerkdienste freigeben.
- `.env`-Dateien, Zugangsdaten, private Schlüssel und sensible Daten niemals in Git veröffentlichen.
- Für Nginx ausschließlich das Laravel-Verzeichnis `public/` als Backend-Webroot verwenden.
- Keine pauschalen Dateiberechtigungen wie `chmod 777` verwenden.
- Externe Freigaben erst nach Überprüfung der Anwendungssicherheit vornehmen.

## 7. Rollen und Berechtigungen

MyPlanner unterscheidet zwischen persönlichen Projekten und gemeinsamen Gruppenprojekten.

Bei gemeinsamen Projekten sind insbesondere folgende Rollen zu berücksichtigen:

- Admin
- Product Owner
- Member

Rollen und Berechtigungen müssen zentral und nachvollziehbar umgesetzt werden.

Änderungen an bestehenden Berechtigungsregeln müssen vorher abgestimmt werden. Die Benutzeroberfläche darf keine Berechtigungen vortäuschen, die serverseitig nicht vorhanden sind.

## 8. UI und UX

Die Benutzeroberfläche soll modern, aufgeräumt und intuitiv gestaltet werden.

Designrichtung:

- Apple-inspirierte Gestaltung.
- Sinnvolle Kombination aus Material- und Cupertino-Komponenten.
- Einheitliche Abstände, Typografie, Farben und Rundungen.
- Dezente Animationen und Übergänge.
- Klare visuelle Hierarchie.
- Konsistente Interaktionselemente.
- Möglichst wenige unnötige Bedienelemente.

Responsive Anforderungen:

- Smartphone, Tablet und Desktop berücksichtigen.
- Keine ausschließlich für Desktop ausgelegten Layouts.
- Bildschirmüberläufe und abgeschnittene Inhalte vermeiden.
- Diagramme für kleine Bildschirme optimieren.
- Touch-Bedienung sowie Maus- und Tastaturbedienung berücksichtigen.
- Barrierefreiheit, Kontraste und lesbare Schriftgrößen beachten.

Themes sollen zentral verwaltet werden. Vorgesehen sind Light, Dark sowie perspektivisch weitere Themes wie Ocean und Forest.

## 9. Plattformübergreifende Entwicklung

- Plattformabhängige APIs nicht unkontrolliert im gemeinsamen Flutter-Code verwenden.
- Browser-spezifische Funktionen von nativen Funktionen trennen.
- Direkte Web-Abhängigkeiten auf ihre Notwendigkeit überprüfen.
- Datei-Uploads, Downloads und Bildverarbeitung plattformübergreifend berücksichtigen.
- API-Adressen konfigurierbar gestalten.
- Änderungen auf Web und Android überprüfen.
- iOS-Kompatibilität bei neuen Implementierungen berücksichtigen.

## 10. Tests und Qualitätssicherung

Neue Funktionen und sicherheitsrelevante Änderungen sollen durch geeignete Tests abgesichert werden.

### Laravel

- PHPUnit und Laravel Feature Tests verwenden.
- Authentifizierung und Autorisierung testen.
- Erlaubte und verweigerte Zugriffe testen.
- Gruppen- und Projektgrenzen überprüfen.
- Validierung und Fehlerfälle testen.
- Migrationen und wiederkehrende Aufgaben überprüfen.
- Testdatenbanken von produktiven Datenbanken trennen.
- Laravel Pint für die Codeformatierung verwenden.

### Flutter

- `flutter analyze` ausführen.
- Dart-Code mit `dart format` formatieren.
- Sinnvolle Unit- und Widget-Tests erstellen.
- Responsive Layouts auf verschiedenen Bildschirmgrößen überprüfen.
- Web- und Android-Builds testen.

Fehlgeschlagene oder nicht ausgeführte Tests müssen ausdrücklich genannt werden.

## 11. Git-Workflow

- Größere Änderungen in separaten Branches durchführen.
- Den Main-Branch möglichst stabil halten.
- Kleine und nachvollziehbare Commits bevorzugen.
- Aussagekräftige Commit-Nachrichten verwenden.
- Änderungen vor einem Commit überprüfen.
- Keine generierten Build-Dateien oder lokalen Entwicklungsdaten versionieren.
- Keine Zugangsdaten oder privaten Konfigurationsdateien committen.
- Keine destruktiven Git-Befehle ohne ausdrückliche Zustimmung ausführen.

Empfohlene Branch-Präfixe:

- `feature/` – neue Funktionen
- `fix/` – Fehlerkorrekturen
- `security/` – Sicherheitsverbesserungen
- `refactor/` – interne Codeverbesserungen
- `chore/` – Wartung und Projektorganisation
- `docs/` – Dokumentation

## 12. Dokumentation

Die Projektdokumentation wird zentral im Repository gepflegt.

- `README.md`: Projektbeschreibung, Installation und Nutzung.
- `AGENTS.md`: Entwicklungsregeln und Zusammenarbeit.
- `ROADMAP.md`: geplante Funktionen und Entwicklungsphasen.
- `LICENSE`: Lizenzbedingungen des Projekts.

Dokumentation muss mit dem tatsächlichen Projektzustand übereinstimmen.

Geplante Funktionen dürfen nicht als bereits implementiert beschrieben werden.

## 13. Entwicklungsprioritäten

Bei technischen Entscheidungen gilt folgende Reihenfolge:

1. Sicherheit und Datenschutz.
2. Korrektheit und Stabilität.
3. Wartbarkeit und Verständlichkeit.
4. Plattformübergreifende Kompatibilität.
5. Benutzerfreundlichkeit.
6. Performance und Ressourcenverbrauch.
7. Neue Funktionen und visuelle Verbesserungen.

Konkrete Entwicklungsphasen und geplante Funktionen werden in der `ROADMAP.md` gepflegt.

## 14. Lizenz

MyPlanner steht unter der MIT-Lizenz.

Die zentrale Lizenzdatei befindet sich im Hauptverzeichnis des Repositorys.

Lizenzbedingungen verwendeter Drittanbieter-Abhängigkeiten müssen berücksichtigt werden.

## Code-Kommentare und Verständlichkeit

- Code muss langfristig verständlich und wartbar bleiben.
- Code-Kommentare werden grundsätzlich auf Deutsch geschrieben.
- Englische Klassen-, Methoden- und Variablennamen bleiben erhalten.
- Neue oder vollständig ersetzte Methoden erhalten einen kurzen
  Kommentar, der ihren Zweck beschreibt.
- Größere Methoden werden durch sinnvolle Kommentare in logisch
  zusammenhängende Abschnitte unterteilt.
- Bei vollständigem Ersetzen einer Datei müssen wichtige bestehende
  Kommentare erhalten oder sinnvoll überarbeitet werden.
- Sicherheitsrelevante Prüfungen, Berechtigungen, Validierungen,
  Transaktionen und besondere Fehlerbehandlungen werden erläutert.
- Asynchrone Abläufe, Zustandsänderungen und plattformspezifische
  Besonderheiten werden bei Bedarf kommentiert.
- Kommentare erklären insbesondere den Zweck und die Gründe einer
  Implementierung, nicht nur deren technische Ausführung.
- Unnötige Kommentare zu selbsterklärendem Code sind zu vermeiden.
- Veraltete oder irreführende Kommentare werden bei Änderungen
  des betreffenden Codes aktualisiert oder entfernt.
- Diese Regeln gelten sowohl für Laravel/PHP als auch für Flutter/Dart
  sowie für automatisierte Tests und Konfigurationsdateien.
- Auch bei vorgeschlagenen Codeänderungen und einzelnen Codebeispielen
  müssen diese Regeln berücksichtigt werden.
- Der Entwickler soll den Code eigenständig verstehen, überprüfen
  und später ohne KI-Unterstützung weiterentwickeln können.

## Gestaltung neuer Benutzeroberflächen

- Neue UI-Komponenten werden unmittelbar in einem modernen, Apple-inspirierten Design umgesetzt.
- Die Gestaltung berücksichtigt responsive Layouts für Desktop, Tablet und Smartphone.
- Bestehende Themes sowie Light- und Dark-Mode werden unterstützt.
- Wiederverwendbare Komponenten werden gegenüber mehrfach implementierten Dialogen und Widgets bevorzugt.
- Neue Oberflächen werden nicht bewusst provisorisch gestaltet, um sie erst in einer späteren Designphase zu modernisieren.
- Die bestehende Oberfläche wird schrittweise bei fachlichen Änderungen modernisiert.
- Die Kompatibilität mit Flutter Web, Android und perspektivisch iOS bleibt erhalten.
