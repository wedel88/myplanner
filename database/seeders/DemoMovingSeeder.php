<?php

namespace Database\Seeders;

use App\Models\Container;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoMovingSeeder extends Seeder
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
                'julia@myplanner.example'
            )->firstOrFail();

            $project = Project::firstOrCreate(
                [
                    'name' => 'Wohnungswechsel',
                    'user_id' => $owner->id,
                    'group_id' => null,
                ],
                [
                    'description' => 'Planung eines Wohnungswechsels innerhalb Hamburgs – von der Wohnungssuche bis zur Einrichtung der neuen Wohnung.',
                    'sort_order' => 0,
                    'is_archived' => false,
                    'is_template' => false,
                    'due_at' => now()->addDays(90)->endOfDay(),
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
                'content' => 'Für den Umzug stehen insgesamt drei Monate zur Verfügung. Wichtig sind eine gute Verkehrsanbindung und ausreichend Platz für einen Arbeitsplatz.',
            ]);

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Vor der endgültigen Wohnungsentscheidung müssen alle laufenden Kosten und einmaligen Umzugskosten berücksichtigt werden.',
            ]);

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Alle Termine, Besichtigungen und Wohnungssituationen sind fiktive Demodaten.',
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
                ? $scheduledAt?->copy()->utc()
                : $scheduledAt?->copy()->subDays(3)->utc(),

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
            $task->created_at = $scheduledAt->copy()->subDays(7)->utc();
            $task->updated_at = $scheduledAt->copy()->subDay()->utc();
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
                'name' => 'Planung & Vorbereitung',
                'force_status' => null,
                'tasks' => [
                    [
                        'Umzugsbudget erstellen',
                        'in_progress',
                        7,
                        'none',
                        'Einmalige und monatliche Kosten für den Wohnungswechsel kalkulieren.',
                        [
                            'Maximale Warmmiete festlegen',
                            'Mietkaution berücksichtigen',
                            'Transportkosten kalkulieren',
                            'Kosten für Möbel berücksichtigen',
                            'Finanzielle Reserve einplanen',
                        ],
                    ],
                    [
                        'Bevorzugte Stadtteile vergleichen',
                        'in_progress',
                        10,
                        'none',
                        'Eimsbüttel, Altona, Barmbek und Winterhude anhand persönlicher Anforderungen vergleichen.',
                        [
                            'Mietpreise vergleichen',
                            'Verkehrsanbindung prüfen',
                            'Einkaufsmöglichkeiten recherchieren',
                            'Entfernung zum Arbeitsplatz prüfen',
                        ],
                    ],
                    [
                        'Anforderungen an die Wohnung definieren',
                        'open',
                        8,
                        'none',
                        'Eine Übersicht über notwendige und optionale Eigenschaften der neuen Wohnung erstellen.',
                        [
                            'Mindestwohnfläche festlegen',
                            'Zimmeranzahl bestimmen',
                            'Platz für Homeoffice berücksichtigen',
                            'Internetverfügbarkeit berücksichtigen',
                        ],
                    ],
                    [
                        'Vorhandene Möbel inventarisieren',
                        'open',
                        20,
                        'none',
                        'Entscheiden, welche Möbel mitgenommen, verkauft oder entsorgt werden.',
                        [
                            'Möbel fotografieren',
                            'Abmessungen dokumentieren',
                            'Nicht benötigte Möbel markieren',
                        ],
                    ],
                    [
                        'Einrichtungsideen sammeln',
                        'open',
                        null,
                        'none',
                        'Ideen für Wohnzimmer, Schlafzimmer und Arbeitsplatz sammeln.',
                        [],
                    ],
                ],
            ],
            [
                'name' => 'Wohnungssuche',
                'force_status' => null,
                'tasks' => [
                    [
                        'Neue Wohnungsangebote prüfen',
                        'open',
                        0,
                        'daily',
                        'Neue Angebote recherchieren und geeignete Wohnungen vormerken.',
                        [
                            'Wohnungsportale überprüfen',
                            'Angebote vergleichen',
                            'Interessante Wohnungen speichern',
                        ],
                    ],
                    [
                        'Wohnungsanfragen verschicken',
                        'open',
                        0,
                        'daily',
                        'Individuelle Anfragen für geeignete Wohnungsangebote vorbereiten.',
                        [
                            'Passende Angebote auswählen',
                            'Anfragen formulieren',
                            'Versendete Anfragen dokumentieren',
                        ],
                    ],
                    [
                        'Wohnungsbesichtigung in Eimsbüttel',
                        'open',
                        14,
                        'none',
                        'Fiktiver Besichtigungstermin. Beispielort: Hamburg-Eimsbüttel. Zustand, Ausstattung und Umgebung der Wohnung prüfen.',
                        [
                            'Anreise planen',
                            'Fragen vorbereiten',
                            'Wohnungszustand dokumentieren',
                            'Nebenkosten erfragen',
                        ],
                    ],
                    [
                        'Wohnungsangebote vergleichen',
                        'open',
                        6,
                        'weekly',
                        'Alle vorgemerkten Wohnungen regelmäßig bewerten.',
                        [
                            'Gesamtkosten vergleichen',
                            'Wohnungsgröße vergleichen',
                            'Lage bewerten',
                            'Favoriten aktualisieren',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Verträge & Organisation',
                'force_status' => null,
                'tasks' => [
                    [
                        'Mietvertrag prüfen',
                        'open',
                        35,
                        'none',
                        'Nach einer Wohnungszusage den Mietvertrag sorgfältig überprüfen.',
                        [
                            'Miethöhe überprüfen',
                            'Nebenkosten überprüfen',
                            'Kaution überprüfen',
                            'Vertragsbedingungen lesen',
                        ],
                    ],
                    [
                        'Bisherigen Mietvertrag kündigen',
                        'open',
                        42,
                        'none',
                        'Kündigungsfrist und vertragliche Voraussetzungen prüfen. Erst nach gesicherter neuer Wohnung kündigen.',
                        [
                            'Kündigungsfrist überprüfen',
                            'Kündigung vorbereiten',
                            'Zugang der Kündigung dokumentieren',
                        ],
                    ],
                    [
                        'Internetanschluss organisieren',
                        'open',
                        55,
                        'none',
                        'Internetverfügbarkeit an der neuen Adresse prüfen und Anschluss organisieren.',
                        [
                            'Anbieter vergleichen',
                            'Verfügbarkeit prüfen',
                            'Anschlusstermin vereinbaren',
                        ],
                    ],
                    [
                        'Stromversorgung organisieren',
                        'open',
                        60,
                        'none',
                        'Stromvertrag für die neue Wohnung vorbereiten.',
                        [
                            'Tarife vergleichen',
                            'Vertragsbeginn abstimmen',
                            'Zählerdaten vorbereiten',
                        ],
                    ],
                    [
                        'Adressänderungen vorbereiten',
                        'open',
                        85,
                        'none',
                        'Eine Checkliste aller Stellen erstellen, die über die neue Adresse informiert werden müssen.',
                        [
                            'Arbeitgeber informieren',
                            'Bank informieren',
                            'Versicherungen informieren',
                            'Nachsendeauftrag prüfen',
                            'Behördliche Ummeldung vorbereiten',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Umzug & Einrichtung',
                'force_status' => null,
                'tasks' => [
                    [
                        'Umzugstransport organisieren',
                        'open',
                        65,
                        'none',
                        'Transportmöglichkeiten vergleichen und einen Umzugstermin vorbereiten.',
                        [
                            'Transporter oder Umzugsfirma vergleichen',
                            'Helfer organisieren',
                            'Transporttermin bestätigen',
                            'Parkmöglichkeiten prüfen',
                        ],
                    ],
                    [
                        'Umzugskartons packen',
                        'open',
                        78,
                        'none',
                        'Haushaltsgegenstände systematisch verpacken und beschriften.',
                        [
                            'Kartons besorgen',
                            'Bücher und Dekoration verpacken',
                            'Kleidung verpacken',
                            'Küchengegenstände verpacken',
                            'Kartons beschriften',
                        ],
                    ],
                    [
                        'Wohnungsübergabe durchführen',
                        'open',
                        82,
                        'none',
                        'Fiktiver Übergabetermin für die neue Wohnung.',
                        [
                            'Übergabeprotokoll vorbereiten',
                            'Zählerstände dokumentieren',
                            'Vorhandene Schäden dokumentieren',
                            'Schlüssel entgegennehmen',
                        ],
                    ],
                    [
                        'Neue Wohnung einrichten',
                        'open',
                        90,
                        'none',
                        'Die wichtigsten Wohnbereiche nach dem Umzug einrichten.',
                        [
                            'Schlafzimmer einrichten',
                            'Küche einrichten',
                            'Arbeitsplatz aufbauen',
                            'Wohnzimmer einrichten',
                            'Internetverbindung testen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Erledigt',
                'force_status' => 'completed',
                'tasks' => [
                    [
                        'Persönliche Umzugsziele festlegen',
                        'completed',
                        -14,
                        'none',
                        'Die Gründe für den Wohnungswechsel und persönliche Ziele dokumentieren.',
                        [
                            'Umzugsgründe dokumentieren',
                            'Gewünschten Zeitraum bestimmen',
                            'Prioritäten festlegen',
                        ],
                    ],
                    [
                        'Unterlagen für Wohnungsbewerbungen vorbereiten',
                        'completed',
                        -7,
                        'none',
                        'Benötigte Unterlagen für zukünftige Wohnungsbewerbungen zusammenstellen.',
                        [
                            'Einkommensnachweise vorbereiten',
                            'Selbstauskunft vorbereiten',
                            'Weitere erforderliche Nachweise sammeln',
                            'Dokumente sicher ablegen',
                        ],
                    ],
                ],
            ],
        ];
    }
}
