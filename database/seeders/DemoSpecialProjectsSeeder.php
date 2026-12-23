<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSpecialProjectsSeeder extends Seeder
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

            $this->createProject(
                $owner,
                'Reiseplanung 2026',
                'Archivierte Planung einer abgeschlossenen fiktiven Reise.',
                2,
                true,
                false,
                $this->travelColumns()
            );

            $this->createProject(
                $owner,
                'Veranstaltungsplanung',
                'Wiederverwendbare Projektvorlage für die Organisation von Veranstaltungen.',
                3,
                false,
                true,
                $this->eventColumns()
            );
        });
    }

    private function createProject(
        User $owner,
        string $name,
        string $description,
        int $sortOrder,
        bool $archived,
        bool $template,
        array $columns
    ): void {
        $project = Project::firstOrCreate(
            [
                'name' => $name,
                'user_id' => $owner->id,
                'group_id' => null,
            ],
            [
                'description' => $description,
                'sort_order' => $sortOrder,
                'is_archived' => $archived,
                'is_template' => $template,
                'due_at' => $archived
                    ? now()->subDays(30)->endOfDay()
                    : null,
            ]
        );

        foreach ($columns as $position => $column) {
            $container = $project->containers()->firstOrCreate(
                ['name' => $column['name']],
                [
                    'position' => $position,
                    'force_status' => null,
                ]
            );

            foreach ($column['tasks'] as $index => $data) {
                [
                    $title,
                    $description,
                    $dueDays,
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
                    continue;
                }

                $dueAt = $dueDays === null
                    ? null
                    : now()->addDays($dueDays)->setTime(17, 0);

                $task = $container->tasks()->make([
                    'title' => $title,
                    'description' => $description,
                    'status' => $archived ? 'completed' : 'open',
                    'is_ready' => $archived,
                    'assigned_user_id' => $template
                        ? null
                        : $owner->id,
                    'position' => $index,
                    // Archivierte Aufgaben behalten ihre historische
                    // Tagesplanung, Vorlagen benötigen keine festen Termine.
                    'planned_start_at' => $dueAt?->copy()
                        ->setTimezone(config('planner.timezone'))
                        ->subDays(5)
                        ->startOfDay()
                        ->utc(),

                    'planned_start_has_time' => false,

                    'due_at' => $dueAt?->copy()
                        ->setTimezone(config('planner.timezone'))
                        ->endOfDay()
                        ->utc(),

                    'due_has_time' => false,

                    'recurrence' => 'none',
                ]);

                if ($archived && $dueAt !== null) {
                    $task->created_at = $dueAt->copy()->subDays(10);
                    $task->updated_at = $dueAt->copy()->subDay();
                }

                $task->save();

                foreach ($subtasks as $subtaskPosition => $subtaskTitle) {
                    $subtask = $task->subtasks()->make([
                        'title' => $subtaskTitle,
                        'is_completed' => $archived,
                    ]);

                    $subtask->position = $subtaskPosition;
                    $subtask->save();
                }
            }
        }

        if ($archived) {
            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Die Reise wurde erfolgreich abgeschlossen. Das Projekt bleibt zur späteren Nachvollziehbarkeit archiviert.',
            ]);
        }
    }

    private function travelColumns(): array
    {
        return [
            [
                'name' => 'Reiseplanung',
                'tasks' => [
                    [
                        'Reiseziel auswählen',
                        'Geeignete Reiseziele vergleichen und eine Entscheidung treffen.',
                        -90,
                        [
                            'Reiseziele recherchieren',
                            'Reisezeitraum vergleichen',
                            'Reiseziel festlegen',
                        ],
                    ],
                    [
                        'Reisebudget erstellen',
                        'Alle voraussichtlichen Reisekosten kalkulieren.',
                        -85,
                        [
                            'Transportkosten kalkulieren',
                            'Unterkunftskosten kalkulieren',
                            'Tagesbudget festlegen',
                        ],
                    ],
                    [
                        'Reiseroute vorbereiten',
                        'Sehenswürdigkeiten und mögliche Tagesausflüge planen.',
                        -75,
                        [
                            'Sehenswürdigkeiten recherchieren',
                            'Tagesausflüge planen',
                            'Transportmöglichkeiten prüfen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Buchungen',
                'tasks' => [
                    [
                        'Unterkunft buchen',
                        'Geeignete Unterkunft auswählen und Reservierung dokumentieren.',
                        -65,
                        [
                            'Unterkünfte vergleichen',
                            'Reservierung abschließen',
                            'Buchungsbestätigung speichern',
                        ],
                    ],
                    [
                        'An- und Abreise organisieren',
                        'Transport für die Hin- und Rückreise vorbereiten.',
                        -60,
                        [
                            'Verbindungen vergleichen',
                            'Tickets buchen',
                            'Reiseunterlagen speichern',
                        ],
                    ],
                    [
                        'Reiseversicherung überprüfen',
                        'Bestehenden Versicherungsschutz überprüfen.',
                        -55,
                        [
                            'Versicherungsbedingungen prüfen',
                            'Notfallkontakte speichern',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Vorbereitung',
                'tasks' => [
                    [
                        'Reisedokumente überprüfen',
                        'Benötigte Dokumente auf Vollständigkeit prüfen.',
                        -50,
                        [
                            'Ausweisdokumente prüfen',
                            'Buchungsbestätigungen sammeln',
                            'Notfallinformationen vorbereiten',
                        ],
                    ],
                    [
                        'Gepäck vorbereiten',
                        'Eine vollständige Packliste abarbeiten.',
                        -45,
                        [
                            'Kleidung einpacken',
                            'Elektronik vorbereiten',
                            'Hygieneartikel einpacken',
                            'Reisedokumente einpacken',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Nachbereitung',
                'tasks' => [
                    [
                        'Reisekosten auswerten',
                        'Tatsächliche Kosten mit dem geplanten Budget vergleichen.',
                        -35,
                        [
                            'Ausgaben zusammentragen',
                            'Gesamtkosten berechnen',
                            'Budget vergleichen',
                        ],
                    ],
                    [
                        'Reiseerinnerungen organisieren',
                        'Fotos und persönliche Reiseinformationen sortieren.',
                        -30,
                        [
                            'Fotos sortieren',
                            'Reisenotizen zusammenfassen',
                            'Erinnerungen sichern',
                        ],
                    ],
                ],
            ],
        ];
    }

    private function eventColumns(): array
    {
        return [
            [
                'name' => 'Konzept & Planung',
                'tasks' => [
                    [
                        'Veranstaltungsziel definieren',
                        'Zweck, Zielgruppe und gewünschtes Ergebnis festlegen.',
                        null,
                        [
                            'Veranstaltungsziel formulieren',
                            'Zielgruppe definieren',
                            'Erfolgskriterien festlegen',
                        ],
                    ],
                    [
                        'Veranstaltungsbudget erstellen',
                        'Voraussichtliche Kosten und verfügbare Mittel kalkulieren.',
                        null,
                        [
                            'Raumkosten kalkulieren',
                            'Technikkosten kalkulieren',
                            'Verpflegung berücksichtigen',
                            'Finanzielle Reserve einplanen',
                        ],
                    ],
                    [
                        'Termin und Veranstaltungsort festlegen',
                        'Geeignete Termine und Veranstaltungsorte vergleichen.',
                        null,
                        [
                            'Termine abstimmen',
                            'Veranstaltungsorte vergleichen',
                            'Verfügbarkeit prüfen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Organisation',
                'tasks' => [
                    [
                        'Veranstaltungsprogramm erstellen',
                        'Den zeitlichen Ablauf und die Programmpunkte planen.',
                        null,
                        [
                            'Programmpunkte sammeln',
                            'Zeitplan erstellen',
                            'Pausen berücksichtigen',
                        ],
                    ],
                    [
                        'Technische Ausstattung organisieren',
                        'Benötigte Technik und Infrastruktur vorbereiten.',
                        null,
                        [
                            'Audioausstattung prüfen',
                            'Präsentationstechnik organisieren',
                            'Internetverbindung prüfen',
                            'Techniktest durchführen',
                        ],
                    ],
                    [
                        'Teilnehmermanagement vorbereiten',
                        'Einladungen und Anmeldungen organisieren.',
                        null,
                        [
                            'Teilnehmerliste vorbereiten',
                            'Einladungen erstellen',
                            'Anmeldungen dokumentieren',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Durchführung',
                'tasks' => [
                    [
                        'Veranstaltungsort vorbereiten',
                        'Alle notwendigen Vorbereitungen vor Ort durchführen.',
                        null,
                        [
                            'Raum vorbereiten',
                            'Technik aufbauen',
                            'Beschilderung vorbereiten',
                            'Materialien bereitstellen',
                        ],
                    ],
                    [
                        'Veranstaltung durchführen',
                        'Den geplanten Veranstaltungsablauf koordinieren.',
                        null,
                        [
                            'Teilnehmer begrüßen',
                            'Programm koordinieren',
                            'Zeitplan überwachen',
                            'Offene Probleme dokumentieren',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Nachbereitung',
                'tasks' => [
                    [
                        'Teilnehmerfeedback auswerten',
                        'Rückmeldungen sammeln und Verbesserungspotenziale identifizieren.',
                        null,
                        [
                            'Feedback sammeln',
                            'Rückmeldungen auswerten',
                            'Verbesserungen dokumentieren',
                        ],
                    ],
                    [
                        'Veranstaltung abschließen',
                        'Finanzielle und organisatorische Nachbereitung durchführen.',
                        null,
                        [
                            'Rechnungen überprüfen',
                            'Gesamtkosten auswerten',
                            'Dokumentation abschließen',
                            'Erkenntnisse festhalten',
                        ],
                    ],
                ],
            ],
        ];
    }
}
