<?php

namespace Database\Seeders;

use App\Models\Container;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoLearningSeeder extends Seeder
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
                'thomas@myplanner.example'
            )->firstOrFail();

            $project = Project::firstOrCreate(
                [
                    'name' => 'Weiterbildung & Entwicklung',
                    'user_id' => $owner->id,
                    'group_id' => null,
                ],
                [
                    'description' => 'Persönliche Weiterbildung in den Bereichen Softwareentwicklung, Linux, Datenbanken, Netzwerke und IT-Sicherheit.',
                    'sort_order' => 0,
                    'is_archived' => false,
                    'is_template' => false,
                    'due_at' => now()->addDays(180)->endOfDay(),
                ]
            );

            foreach ($this->columns() as $position => $column) {
                $container = $project->containers()->firstOrCreate(
                    ['name' => $column['name']],
                    [
                        'position' => $position,
                        'force_status' => $column['force_status'],
                    ]
                );

                foreach ($column['tasks'] as $index => $data) {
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
                'content' => 'Ziel ist es, innerhalb von sechs Monaten die technischen Grundlagen zu vertiefen und mehrere praktische Projekte umzusetzen.',
            ]);

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Regelmäßige praktische Übungen sind wichtiger als das reine Konsumieren von Lernmaterialien.',
            ]);

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Der Lernfortschritt soll monatlich ausgewertet und die weitere Planung bei Bedarf angepasst werden.',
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
            $recurrence,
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

        // Erstellt die Zeitplanung in der fachlichen Zeitzone.
        $scheduledAt = $dueDays === null
            ? null
            : now(config('planner.timezone'))
                ->addDays($dueDays)
                ->setTime(17, 0);

        $isRecurring = $recurrence !== 'none';
        $completed = $status === 'completed';

        $task = $container->tasks()->make([
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'is_ready' => $completed,
            'assigned_user_id' => $owner->id,
            'position' => $position,

            'planned_start_at' => $isRecurring
                ? $scheduledAt
                : $scheduledAt?->copy()->subDays(7)->utc(),

            'due_at' => $isRecurring
                ? null
                : $scheduledAt?->copy()->utc(),
            // Die Demo-Aufgaben verwenden konkrete Uhrzeiten.
            'planned_start_has_time' => $scheduledAt !== null,
            'due_has_time' => ! $isRecurring && $scheduledAt !== null,

            'recurrence' => $recurrence,

            'recurrence_day_of_week' => $recurrence === 'weekly'
                ? $scheduledAt?->dayOfWeekIso
                : null,

            'recurrence_day_of_month' => $recurrence === 'monthly'
                ? $scheduledAt?->day
                : null,
            // Wiederholungsserien laufen standardmäßig unbegrenzt.
            'recurrence_ends_at' => null,
            'recurrence_last_day_of_month' => false,

            // Keine künstlichen Wiederholungen vor dem Demo-Aufbau.
            'recurrence_processed_until' => $isRecurring
                ? now(config('planner.timezone'))->toDateString()
                : null,
        ]);

        if ($completed && $scheduledAt !== null) {
            $task->created_at = $scheduledAt->copy()->subDays(10)->utc();
            $task->updated_at = $scheduledAt->copy()->subDay()->utc();
        }

        // Demonstriert eine Wiederholung am tatsächlichen Monatsende,
        // unabhängig von der Anzahl der Tage des jeweiligen Monats.
        if ($title === 'Monatliche Wissenskontrolle durchführen') {
            $monthEnd = now(config('planner.timezone'))
                ->endOfMonth()
                ->setTime(17, 0);

            $task->planned_start_at = $monthEnd->copy()->utc();
            $task->planned_start_has_time = true;

            $task->recurrence_day_of_month = null;
            $task->recurrence_last_day_of_month = true;
        }
        $task->save();

        foreach ($subtasks as $index => $subtaskTitle) {
            $subtask = $task->subtasks()->make([
                'title' => $subtaskTitle,
                'is_completed' => $completed
                    || ($status === 'in_progress' && $index === 0),
            ]);

            $subtask->position = $index;
            $subtask->save();
        }
    }

    private function columns(): array
    {
        return [
            [
                'name' => 'Lernplanung',
                'force_status' => null,
                'tasks' => [
                    [
                        'Persönlichen Lernplan erstellen',
                        'in_progress',
                        7,
                        'none',
                        'Einen realistischen Lernplan für die kommenden sechs Monate entwickeln.',
                        [
                            'Lernbereiche definieren',
                            'Wöchentliches Zeitbudget festlegen',
                            'Meilensteine planen',
                            'Lernfortschritt dokumentieren',
                        ],
                    ],
                    [
                        'Geeignete Online-Kurse vergleichen',
                        'open',
                        14,
                        'none',
                        'Lernangebote anhand ihrer Inhalte und praktischen Übungen bewerten.',
                        [
                            'Kursinhalte vergleichen',
                            'Voraussetzungen überprüfen',
                            'Geeignete Kurse auswählen',
                        ],
                    ],
                    [
                        'Technische Fachbücher auswählen',
                        'open',
                        null,
                        'none',
                        'Geeignete Fachliteratur für die persönliche Weiterbildung sammeln.',
                        [],
                    ],
                    [
                        'Persönliche Wissenslücken analysieren',
                        'in_progress',
                        10,
                        'none',
                        'Vorhandene Kenntnisse bewerten und Lernprioritäten festlegen.',
                        [
                            'Programmierkenntnisse bewerten',
                            'Datenbankkenntnisse bewerten',
                            'Netzwerkkenntnisse bewerten',
                            'Lernprioritäten festlegen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Programmierung & Praxis',
                'force_status' => null,
                'tasks' => [
                    [
                        'Objektorientierte Programmierung vertiefen',
                        'in_progress',
                        21,
                        'none',
                        'Objektorientierte Konzepte anhand praktischer Beispiele wiederholen.',
                        [
                            'Klassen und Objekte verstehen',
                            'Interfaces verwenden',
                            'Vererbung und Komposition vergleichen',
                            'Praktisches Beispiel implementieren',
                        ],
                    ],
                    [
                        'REST API entwickeln',
                        'open',
                        45,
                        'none',
                        'Eine kleine REST API als eigenständiges Lernprojekt entwickeln.',
                        [
                            'Datenmodell erstellen',
                            'API-Endpunkte implementieren',
                            'Eingaben validieren',
                            'Authentifizierung integrieren',
                            'API dokumentieren',
                        ],
                    ],
                    [
                        'Flutter-Grundlagen erlernen',
                        'open',
                        60,
                        'none',
                        'Eine kleine plattformübergreifende Anwendung entwickeln.',
                        [
                            'Dart-Grundlagen lernen',
                            'Widgets verstehen',
                            'Navigation implementieren',
                            'HTTP-Anfragen durchführen',
                            'Responsive Layouts erstellen',
                        ],
                    ],
                    [
                        'Automatisierte Tests schreiben',
                        'open',
                        75,
                        'none',
                        'Die Grundlagen automatisierter Softwaretests praktisch anwenden.',
                        [
                            'Unit Tests verstehen',
                            'Integrationstests erstellen',
                            'Fehlerfälle testen',
                            'Testabdeckung auswerten',
                        ],
                    ],
                    [
                        'Eigenes Portfolio-Projekt entwickeln',
                        'open',
                        150,
                        'none',
                        'Ein vollständiges Softwareprojekt für das persönliche Portfolio umsetzen.',
                        [
                            'Projektidee definieren',
                            'Anforderungen dokumentieren',
                            'Backend entwickeln',
                            'Frontend entwickeln',
                            'Anwendung testen',
                            'Projekt dokumentieren',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'IT & Infrastruktur',
                'force_status' => null,
                'tasks' => [
                    [
                        'Linux-Administration vertiefen',
                        'in_progress',
                        30,
                        'none',
                        'Wichtige Grundlagen der Linux-Systemadministration praktisch anwenden.',
                        [
                            'Dateiberechtigungen verstehen',
                            'Benutzer und Gruppen verwalten',
                            'Systemdienste konfigurieren',
                            'Systemprotokolle auswerten',
                        ],
                    ],
                    [
                        'Netzwerkgrundlagen wiederholen',
                        'open',
                        40,
                        'none',
                        'Grundlegende Netzwerkprotokolle und Netzwerkstrukturen verstehen.',
                        [
                            'IPv4 und IPv6 vergleichen',
                            'Subnetze berechnen',
                            'DNS und DHCP verstehen',
                            'Firewall-Grundlagen lernen',
                        ],
                    ],
                    [
                        'Relationale Datenbanken vertiefen',
                        'open',
                        55,
                        'none',
                        'Datenbankmodelle, SQL-Abfragen und Datenintegrität praktisch untersuchen.',
                        [
                            'Relationale Modelle erstellen',
                            'JOIN-Abfragen üben',
                            'Indizes verstehen',
                            'Transaktionen untersuchen',
                            'Backup und Wiederherstellung testen',
                        ],
                    ],
                    [
                        'IT-Sicherheitsgrundlagen erarbeiten',
                        'open',
                        90,
                        'none',
                        'Sichere Anwendungsentwicklung und grundlegende Schutzmaßnahmen verstehen.',
                        [
                            'Authentifizierung und Autorisierung unterscheiden',
                            'OWASP Top 10 kennenlernen',
                            'Eingabevalidierung untersuchen',
                            'Sichere Passwortspeicherung verstehen',
                            'Sicherheitsupdates überprüfen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Regelmäßige Weiterbildung',
                'force_status' => null,
                'tasks' => [
                    [
                        'Tägliche Programmierübung',
                        'open',
                        0,
                        'daily',
                        'Mindestens 30 Minuten praktische Programmierübungen durchführen.',
                        [
                            'Übungsaufgabe auswählen',
                            'Lösung implementieren',
                            'Ergebnis dokumentieren',
                        ],
                    ],
                    [
                        'Technische Dokumentation lesen',
                        'open',
                        0,
                        'daily',
                        'Regelmäßig technische Dokumentationen und Fachartikel lesen.',
                        [
                            'Interessantes Thema auswählen',
                            'Dokumentation lesen',
                            'Wichtige Erkenntnisse notieren',
                        ],
                    ],
                    [
                        'Wöchentlichen Lernfortschritt überprüfen',
                        'open',
                        7,
                        'weekly',
                        'Die Lernaktivitäten der vergangenen Woche bewerten.',
                        [
                            'Abgeschlossene Übungen überprüfen',
                            'Offene Fragen sammeln',
                            'Nächste Lernwoche planen',
                        ],
                    ],
                    [
                        'Monatliche Wissenskontrolle durchführen',
                        'open',
                        15,
                        'monthly',
                        'Den persönlichen Wissensstand überprüfen und den Lernplan anpassen.',
                        [
                            'Wissenstest durchführen',
                            'Praktische Aufgabe lösen',
                            'Ergebnisse vergleichen',
                            'Lernziele aktualisieren',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Erledigt',
                'force_status' => 'completed',
                'tasks' => [
                    [
                        'Entwicklungswerkzeuge installieren',
                        'completed',
                        -20,
                        'none',
                        'Die grundlegenden Werkzeuge für die persönliche Weiterbildung installieren.',
                        [
                            'VS Code installieren',
                            'Git installieren',
                            'Entwicklungsumgebung konfigurieren',
                        ],
                    ],
                    [
                        'Git-Grundlagen erlernen',
                        'completed',
                        -12,
                        'none',
                        'Grundlegende Versionsverwaltung mit Git praktisch anwenden.',
                        [
                            'Repository erstellen',
                            'Commits erstellen',
                            'Branches verwenden',
                            'Änderungen zusammenführen',
                        ],
                    ],
                    [
                        'Erstes kleines Programm erstellen',
                        'completed',
                        -5,
                        'none',
                        'Ein einfaches Programm als erste praktische Übung umsetzen.',
                        [
                            'Anforderungen definieren',
                            'Programm implementieren',
                            'Ergebnis testen',
                        ],
                    ],
                ],
            ],
        ];
    }
}
