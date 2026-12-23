<?php

namespace Database\Seeders;

use App\Models\Container;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoRoadmapSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'Demo data is only allowed in local and testing environments.'
            );
        }

        $this->call(DemoUsersSeeder::class);

        DB::transaction(function (): void {
            $owner = User::where(
                'email',
                'alex@myplanner.example'
            )->firstOrFail();

            $project = Project::firstOrCreate(
                [
                    'name' => 'MyPlanner – Entwicklungsroadmap',
                    'user_id' => $owner->id,
                    'group_id' => null,
                ],
                [
                    'description' => 'Entwicklung einer sicheren, modernen und plattformübergreifenden Anwendung für Projekt- und Aufgabenmanagement.',
                    'sort_order' => 0,
                    'is_archived' => false,
                    'is_template' => false,
                    'due_at' => null,
                ]
            );

            foreach ($this->phases() as $position => $phase) {
                $container = $project->containers()->firstOrCreate(
                    ['name' => $phase['name']],
                    [
                        'position' => $position,
                        'force_status' => null,
                    ]
                );

                foreach ($phase['tasks'] as $index => $data) {
                    $this->createTask(
                        $project,
                        $container,
                        $owner,
                        $data,
                        $index
                    );
                }
            }

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Sicherheit, Stabilität und Wartbarkeit haben Vorrang vor neuen Funktionen.',
            ]);

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Die Webversion bleibt erhalten. Android wird als zusätzliche Plattform integriert, iOS folgt später.',
            ]);
        });
    }

    private function createTask(
        Project $project,
        Container $container,
        User $owner,
        array $data,
        int $position
    ): void {
        [
            $title,
            $status,
            $dueDays,
            $description,
            $subtasks,
        ] = $data;

        $exists = DB::table('tasks')
            ->whereIn(
                'container_id',
                $project->containers()->pluck('id')
            )
            ->where('title', $title)
            ->whereNull('recurrence_parent_id')
            ->exists();

        if ($exists) {
            return;
        }

        $dueAt = now()
            ->addDays($dueDays)
            ->setTime(17, 0);

        $completed = $status === 'completed';

        $task = $container->tasks()->make([
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'is_ready' => $completed,
            'assigned_user_id' => $owner->id,
            'position' => $position,
            // Roadmap-Aufgaben werden auf Kalendertage geplant.
            'planned_start_at' => $dueAt->copy()
                ->setTimezone(config('planner.timezone'))
                ->subDays(7)
                ->startOfDay()
                ->utc(),

            'planned_start_has_time' => false,

            'due_at' => $dueAt->copy()
                ->setTimezone(config('planner.timezone'))
                ->endOfDay()
                ->utc(),

            'due_has_time' => false,

            'recurrence' => 'none',
        ]);

        if ($completed) {
            $task->created_at = $dueAt->copy()->subDays(10);
            $task->updated_at = $dueAt->copy()->subDay();
        }

        $task->save();

        foreach ($subtasks as $index => $title) {
            $subtask = $task->subtasks()->make([
                'title' => $title,
                'is_completed' => $completed,
            ]);

            $subtask->position = $index;
            $subtask->save();
        }
    }

    private function phases(): array
    {
        return [
            [
                'name' => 'Phase 0 – Grundlagen',
                'tasks' => [
                    [
                        'Debian-Entwicklungsumgebung einrichten',
                        'completed',
                        -12,
                        'Lokale Serverumgebung mit Hyper-V vorbereiten.',
                        [
                            'Debian installieren',
                            'Internes Netzwerk konfigurieren',
                            'Externe Netzwerkschnittstelle einrichten',
                        ],
                    ],
                    [
                        'Server und Netzwerk absichern',
                        'completed',
                        -10,
                        'Entwicklungsdienste ausschließlich über das interne Netzwerk erreichbar machen.',
                        [
                            'nftables konfigurieren',
                            'SSH-Zugriff überprüfen',
                            'Externe Zugriffe blockieren',
                        ],
                    ],
                    [
                        'Backend-Abhängigkeiten installieren',
                        'completed',
                        -8,
                        'PHP, MariaDB, Composer und Git bereitstellen.',
                        [
                            'PHP 8.4 installieren',
                            'MariaDB absichern',
                            'Composer installieren',
                            'PHP-Erweiterungen überprüfen',
                        ],
                    ],
                    [
                        'Repository bereinigen',
                        'in_progress',
                        5,
                        'Nicht benötigte Dateien entfernen und Projektstruktur modernisieren.',
                        [
                            'Laravel-Standarddateien prüfen',
                            'Flutter-Plattformen bereinigen',
                            'Gitignore aktualisieren',
                            'Dokumentation aktualisieren',
                        ],
                    ],
                    [
                        'Datenbankschema konsolidieren',
                        'completed',
                        -1,
                        'Bestehende Migrationen für eine saubere Neuinstallation zusammenführen.',
                        [
                            'Migrationen konsolidieren',
                            'Fremdschlüssel überprüfen',
                            'MariaDB-Migrationen ausführen',
                        ],
                    ],
                    [
                        'Realistische Demodaten erstellen',
                        'in_progress',
                        4,
                        'Modulare Seeder für persönliche Projekte und Gruppenprojekte entwickeln.',
                        [
                            'Demo-Benutzer erstellen',
                            'Unternehmensprojekte erstellen',
                            'Entwicklungsroadmap erstellen',
                            'Weitere persönliche Projekte erstellen',
                            'Wiederholbarkeit überprüfen',
                        ],
                    ],
                    [
                        'Lokale Entwicklungsumgebung fertigstellen',
                        'open',
                        10,
                        'Backend und Flutter-Entwicklung miteinander verbinden.',
                        [
                            'Nginx konfigurieren',
                            'PHP-FPM-Berechtigungen einrichten',
                            'Samba konfigurieren',
                            'Flutter unter Windows verbinden',
                            'Laravel-Scheduler einrichten',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Phase 1 – Sicherheit & API',
                'tasks' => [
                    [
                        'Berechtigungssystem zentralisieren',
                        'open',
                        20,
                        'Gruppenrollen und persönliche Projektberechtigungen serverseitig durchsetzen.',
                        [
                            'Rollenmatrix definieren',
                            'Laravel Policies erstellen',
                            'Gruppenübergreifende Zugriffe verhindern',
                        ],
                    ],
                    [
                        'Projekt- und Aufgabenendpunkte absichern',
                        'open',
                        27,
                        'Alle lesenden und schreibenden API-Endpunkte überprüfen.',
                        [
                            'Projektzugriffe prüfen',
                            'Aufgabenzuweisungen absichern',
                            'Unteraufgaben und Kommentare schützen',
                        ],
                    ],
                    [
                        'Private Dateien und Avatare schützen',
                        'open',
                        34,
                        'Dateizugriffe ausschließlich nach erfolgreicher Autorisierung erlauben.',
                        [
                            'Private Speicherung einrichten',
                            'Download-Endpunkte absichern',
                            'Avatar-Zugriffe überarbeiten',
                        ],
                    ],
                    [
                        'Authentifizierung modernisieren',
                        'open',
                        40,
                        'Anmeldung, Token-Verwaltung und Sitzungen überprüfen.',
                        [
                            'Rate Limiting überprüfen',
                            'Token-Speicherung absichern',
                            'Token-Widerruf testen',
                        ],
                    ],
                    [
                        'Externe API-Integrationen ermöglichen',
                        'open',
                        48,
                        'Externe Anwendungen über eingeschränkte API-Tokens anbinden.',
                        [
                            'Token-Berechtigungen definieren',
                            'Token-Verwaltung entwickeln',
                            'API-Versionierung planen',
                            'OpenAPI-Dokumentation erstellen',
                        ],
                    ],
                    [
                        'Automatisierte Sicherheitstests erstellen',
                        'open',
                        55,
                        'Erlaubte und unerlaubte Zugriffe automatisiert überprüfen.',
                        [
                            'Gruppenisolation testen',
                            'Rollenberechtigungen testen',
                            'Dateizugriffe testen',
                            'API-Token-Berechtigungen testen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Phase 2 – Plattformen',
                'tasks' => [
                    [
                        'Flutter-Abhängigkeiten überprüfen',
                        'open',
                        65,
                        'Stabile und plattformübergreifend kompatible Pakete verwenden.',
                        [
                            'Ungenutzte Pakete identifizieren',
                            'Web-Kompatibilität überprüfen',
                            'Android-Kompatibilität überprüfen',
                        ],
                    ],
                    [
                        'Plattformübergreifende API-Konfiguration',
                        'open',
                        70,
                        'Fest hinterlegte Serveradressen entfernen.',
                        [
                            'Zentrale API-Konfiguration erstellen',
                            'Entwicklungsumgebung konfigurieren',
                            'Produktionskonfiguration vorbereiten',
                        ],
                    ],
                    [
                        'Browserabhängige Funktionen ersetzen',
                        'open',
                        78,
                        'Dateien, Bilder und externe Links plattformübergreifend unterstützen.',
                        [
                            'Dateidownloads überarbeiten',
                            'Externe Links unterstützen',
                            'Bildauswahl und Upload testen',
                        ],
                    ],
                    [
                        'Native Android-App erstellen',
                        'open',
                        90,
                        'MyPlanner als installierbare Android-Anwendung bereitstellen.',
                        [
                            'Android-Berechtigungen konfigurieren',
                            'App-Kennung festlegen',
                            'Physisches Gerät testen',
                            'APK und AAB erstellen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Phase 3 – Funktionen',
                'tasks' => [
                    [
                        'Aufgabenerstellung vereinfachen',
                        'open',
                        100,
                        'Schnelle Erstellung von Aufgaben mit optionalen erweiterten Planungsfeldern.',
                        [
                            'Standardspalte erstellen',
                            'Eingabedialog vereinfachen',
                            'Unteraufgaben per Enter hinzufügen',
                        ],
                    ],
                    [
                        'Status- und Deadline-Logik überarbeiten',
                        'open',
                        110,
                        'Bearbeitungsstatus und zeitlichen Zustand voneinander trennen.',
                        [
                            'Automatische Aufgabenbeendigung entfernen',
                            'Überfällige Aufgaben kennzeichnen',
                            'Begründung bei Aufgabenabbruch erfassen',
                            'Wiedereröffnung unterstützen',
                            'Aufgabenverlauf planen',
                        ],
                    ],
                    [
                        'Wiederkehrende Aufgaben verbessern',
                        'open',
                        120,
                        'Wiederholungsserien zuverlässig und nachvollziehbar verwalten.',
                        [
                            'Serienbeginn und Serienende trennen',
                            'Unteraufgaben übernehmen',
                            'Duplikate verhindern',
                            'Archivierte Projekte ausschließen',
                            'Pausieren und Fortsetzen unterstützen',
                        ],
                    ],
                    [
                        'Favoriten und geografische Orte integrieren',
                        'open',
                        135,
                        'Wichtige Aufgaben markieren und optional mit Orten verbinden.',
                        [
                            'Favoritenfunktion entwickeln',
                            'Optionale Adressen speichern',
                            'Kartenanbieter evaluieren',
                            'Externe Navigation ermöglichen',
                        ],
                    ],
                    [
                        'Kommentare und Projektnavigation verbessern',
                        'open',
                        145,
                        'Zusammenarbeit und Orientierung innerhalb von Projekten verbessern.',
                        [
                            'Kommentaransicht überarbeiten',
                            'Neue Kommentare kennzeichnen',
                            'Projektseitenleiste verbessern',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Phase 4 – Design & UX',
                'tasks' => [
                    [
                        'Zentrales Designsystem entwickeln',
                        'open',
                        155,
                        'Ein konsistentes Apple-inspiriertes Design für alle Plattformen entwickeln.',
                        [
                            'Typografie definieren',
                            'Abstände und Komponenten vereinheitlichen',
                            'Light Theme entwickeln',
                            'Dark Theme entwickeln',
                            'Ocean und Forest vorbereiten',
                        ],
                    ],
                    [
                        'Responsive Benutzeroberfläche erstellen',
                        'open',
                        170,
                        'Bedienung auf Smartphones, Tablets und Desktop-Browsern optimieren.',
                        [
                            'Mobile Navigation entwickeln',
                            'Kanban-Karten optimieren',
                            'Touch- und Mausbedienung unterstützen',
                            'Barrierefreiheit überprüfen',
                        ],
                    ],
                    [
                        'Dashboard und Diagramme modernisieren',
                        'open',
                        185,
                        'Verständliche Statistiken für unterschiedliche Bildschirmgrößen bereitstellen.',
                        [
                            'Diagramme responsiv gestalten',
                            'Fortschrittsberechnung überprüfen',
                            'Überfällige Aufgaben darstellen',
                            'Zeitraumfilter verbessern',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Phase 5 – KI-Integration',
                'tasks' => [
                    [
                        'Lokales Sprachmodell evaluieren',
                        'open',
                        200,
                        'Lokale KI-Dienste hinsichtlich Ressourcenbedarf und Datenschutz untersuchen.',
                        [
                            'Ollama evaluieren',
                            'Geeignete Modelle vergleichen',
                            'Hardwareanforderungen prüfen',
                            'Antwortqualität bewerten',
                        ],
                    ],
                    [
                        'KI-Assistenten integrieren',
                        'open',
                        220,
                        'Optionale KI-Unterstützung über das Laravel-Backend bereitstellen.',
                        [
                            'Unteraufgaben vorschlagen',
                            'Projektzusammenfassungen erstellen',
                            'Priorisierung unterstützen',
                            'Berechtigungen durchsetzen',
                            'Benutzerbestätigung vor Änderungen verlangen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Phase 6 – Qualität & Release',
                'tasks' => [
                    [
                        'Automatisierte Anwendungstests erweitern',
                        'open',
                        235,
                        'Backend und Frontend systematisch auf Fehler überprüfen.',
                        [
                            'Laravel Feature Tests erweitern',
                            'Flutter Widget Tests erstellen',
                            'Wiederholungslogik testen',
                            'Web- und Android-Builds überprüfen',
                        ],
                    ],
                    [
                        'Produktionsumgebung vorbereiten',
                        'open',
                        250,
                        'Sicheren und wartbaren Betrieb der Anwendung vorbereiten.',
                        [
                            'HTTPS konfigurieren',
                            'Backup-Konzept entwickeln',
                            'Monitoring einrichten',
                            'Deployment dokumentieren',
                        ],
                    ],
                    [
                        'Erste stabile Version veröffentlichen',
                        'open',
                        270,
                        'MyPlanner nach erfolgreicher Qualitäts- und Sicherheitsprüfung veröffentlichen.',
                        [
                            'Release-Checkliste abarbeiten',
                            'Android-App signieren',
                            'Benutzerdokumentation erstellen',
                            'Git-Release erstellen',
                        ],
                    ],
                ],
            ],
        ];
    }
}
