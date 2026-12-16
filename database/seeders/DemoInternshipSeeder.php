<?php

namespace Database\Seeders;

use App\Models\Container;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoInternshipSeeder extends Seeder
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
                    'name' => 'Praktikumssuche 2027',
                    'user_id' => $owner->id,
                    'group_id' => null,
                ],
                [
                    'description' => 'Recherche, Bewerbungen und Vorbereitung auf ein Praktikum im Bereich Softwareentwicklung und IT in Hamburg.',
                    'sort_order' => 1,
                    'is_archived' => false,
                    'is_template' => false,
                    'due_at' => now()->addMonths(4)->endOfDay(),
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
                'content' => 'Ziel: regelmäßig passende Unternehmen recherchieren und mindestens drei individuelle Bewerbungsanfragen pro Werktag vorbereiten.',
            ]);

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Besonders interessant sind Unternehmen mit modernen Entwicklungsprozessen, Webentwicklung und mobilen Anwendungen.',
            ]);

            $project->comments()->firstOrCreate([
                'user_id' => $owner->id,
                'content' => 'Alle Unternehmen, Veranstaltungen und Bewerbungssituationen in diesem Projekt dienen ausschließlich als fiktive Demodaten.',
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

        $scheduledAt = $dueDays === null
            ? null
            : now()->addDays($dueDays)->setTime(17, 0);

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
                : $scheduledAt?->copy()->subDays(3),

            'planned_end_at' => $isRecurring
                ? $scheduledAt
                : $scheduledAt?->copy()->subDay(),

            'due_at' => $isRecurring
                ? null
                : $scheduledAt,

            'recurrence' => $recurrence,

            'recurrence_day_of_week' => $recurrence === 'weekly'
                ? $scheduledAt?->dayOfWeekIso
                : null,

            'recurrence_day_of_month' => $recurrence === 'monthly'
                ? $scheduledAt?->day
                : null,
        ]);

        if ($completed && $scheduledAt !== null) {
            $task->created_at = $scheduledAt->copy()->subDays(7);
            $task->updated_at = $scheduledAt->copy()->subDay();
        }

        if ($status === 'closed_incomplete') {
            $task->created_at = now()->subDays(14);
            $task->updated_at = now()->subDays(2);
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
                'name' => 'Recherche',
                'force_status' => null,
                'tasks' => [
                    [
                        'IT-Unternehmen in Hamburg recherchieren',
                        'in_progress',
                        7,
                        'none',
                        'Eine Liste geeigneter Unternehmen aus den Bereichen Softwareentwicklung, Webentwicklung und IT-Dienstleistungen erstellen.',
                        [
                            'Unternehmen recherchieren',
                            'Technologien vergleichen',
                            'Ansprechpartner finden',
                            'Karriereseiten speichern',
                        ],
                    ],
                    [
                        'Praktikumsportale prüfen',
                        'open',
                        0,
                        'daily',
                        'Neue Praktikumsangebote auf geeigneten Stellenportalen prüfen.',
                        [
                            'Neue Angebote suchen',
                            'Anforderungen überprüfen',
                            'Interessante Angebote speichern',
                        ],
                    ],
                    [
                        'Jobmessen und Karriereveranstaltungen recherchieren',
                        'open',
                        14,
                        'none',
                        'Geeignete Veranstaltungen in Hamburg und Umgebung recherchieren.',
                        [
                            'Veranstaltungstermine prüfen',
                            'Teilnehmende Unternehmen recherchieren',
                            'Anreise planen',
                        ],
                    ],
                    [
                        'Anforderungen der Unternehmen vergleichen',
                        'open',
                        10,
                        'none',
                        'Technische Anforderungen und gewünschte Kenntnisse gegenüberstellen.',
                        [
                            'Programmiersprachen vergleichen',
                            'Frameworks vergleichen',
                            'Eigene Wissenslücken identifizieren',
                        ],
                    ],
                    [
                        'Unternehmensbewertungen lesen',
                        'open',
                        null,
                        'none',
                        'Arbeitsumgebung, Betreuung und Entwicklungsmöglichkeiten vergleichen.',
                        [],
                    ],
                    [
                        'Suchstrategie überprüfen',
                        'open',
                        6,
                        'weekly',
                        'Die bisherige Suche bewerten und gegebenenfalls anpassen.',
                        [
                            'Bewerbungserfolge auswerten',
                            'Suchradius überprüfen',
                            'Neue Suchbegriffe ausprobieren',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Bewerbungen',
                'force_status' => null,
                'tasks' => [
                    [
                        'Weitere Bewerbungsanfragen verschicken',
                        'open',
                        0,
                        'daily',
                        'Regelmäßig individuelle Bewerbungen für geeignete Praktikumsstellen vorbereiten und verschicken.',
                        [
                            'Drei passende Unternehmen auswählen',
                            'Anschreiben individualisieren',
                            'Bewerbungsunterlagen überprüfen',
                            'Bewerbungen verschicken',
                            'Bewerbungsstatus dokumentieren',
                        ],
                    ],
                    [
                        'Lebenslauf aktualisieren',
                        'in_progress',
                        5,
                        'none',
                        'Den Lebenslauf auf aktuelle Kenntnisse und Projekte abstimmen.',
                        [
                            'Technische Kenntnisse ergänzen',
                            'MyPlanner als Projekt aufnehmen',
                            'Layout überprüfen',
                            'PDF exportieren',
                        ],
                    ],
                    [
                        'Anschreiben vorbereiten',
                        'in_progress',
                        4,
                        'none',
                        'Eine flexible Grundlage für individuelle Bewerbungen erstellen.',
                        [
                            'Motivation formulieren',
                            'Eigene Stärken beschreiben',
                            'Projektbeispiele ergänzen',
                        ],
                    ],
                    [
                        'GitHub-Portfolio pflegen',
                        'open',
                        10,
                        'monthly',
                        'Öffentliche Projekte und deren Dokumentation regelmäßig überprüfen.',
                        [
                            'README-Dateien aktualisieren',
                            'Projekte auf Fehler prüfen',
                            'Screenshots ergänzen',
                        ],
                    ],
                    [
                        'Initiativbewerbung vorbereiten',
                        'open',
                        12,
                        'none',
                        'Eine Bewerbung für ein Unternehmen ohne ausgeschriebene Praktikumsstelle vorbereiten.',
                        [
                            'Unternehmen analysieren',
                            'Ansprechpartner recherchieren',
                            'Individuelle Motivation formulieren',
                        ],
                    ],
                    [
                        'Bewerbungsübersicht aktualisieren',
                        'open',
                        5,
                        'weekly',
                        'Alle verschickten Bewerbungen und offenen Rückmeldungen dokumentieren.',
                        [
                            'Neue Bewerbungen eintragen',
                            'Antworten dokumentieren',
                            'Nachfass-Termine überprüfen',
                        ],
                    ],
                    [
                        'Bewerbungsunterlagen auf Vollständigkeit prüfen',
                        'open',
                        8,
                        'none',
                        'Alle benötigten Dokumente für zukünftige Bewerbungen vorbereiten.',
                        [
                            'Lebenslauf prüfen',
                            'Zeugnisse prüfen',
                            'Anschreiben prüfen',
                            'Dateinamen vereinheitlichen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Rückmeldungen & Termine',
                'force_status' => null,
                'tasks' => [
                    [
                        'E-Mail-Postfach auf Rückmeldungen prüfen',
                        'open',
                        0,
                        'daily',
                        'Neue Antworten auf Bewerbungen prüfen und dokumentieren.',
                        [
                            'Posteingang überprüfen',
                            'Spam-Ordner überprüfen',
                            'Rückmeldungen dokumentieren',
                        ],
                    ],
                    [
                        'Bei Unternehmen nachfragen',
                        'open',
                        7,
                        'weekly',
                        'Bei länger unbeantworteten Bewerbungen höflich nach dem aktuellen Stand fragen.',
                        [
                            'Offene Bewerbungen identifizieren',
                            'Nachrichten vorbereiten',
                            'Rückmeldungen dokumentieren',
                        ],
                    ],
                    [
                        'Vorstellungsgespräch vorbereiten',
                        'in_progress',
                        16,
                        'none',
                        'Fiktives Vorstellungsgespräch bei einem Hamburger Softwareunternehmen vorbereiten.',
                        [
                            'Unternehmen recherchieren',
                            'Selbstvorstellung üben',
                            'Technische Fragen vorbereiten',
                            'Eigene Fragen formulieren',
                        ],
                    ],
                    [
                        'Jobmesse besuchen',
                        'open',
                        45,
                        'none',
                        'Fiktiver Messetermin. Beispielort: Hamburg Messe, Messeplatz 1, Hamburg. Der Termin stellt keine tatsächliche Veranstaltung dar.',
                        [
                            'Anreise planen',
                            'Interessante Unternehmen auswählen',
                            'Lebenslauf mitnehmen',
                            'Gespräche dokumentieren',
                            'Kontakte nachbereiten',
                        ],
                    ],
                    [
                        'Praktikumsangebote vergleichen',
                        'open',
                        60,
                        'none',
                        'Mögliche Angebote anhand der persönlichen Ziele bewerten.',
                        [
                            'Aufgabenbereiche vergleichen',
                            'Betreuung vergleichen',
                            'Arbeitszeiten vergleichen',
                            'Anfahrtswege vergleichen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Erledigt',
                'force_status' => 'completed',
                'tasks' => [
                    [
                        'Persönliche Praktikumsziele definieren',
                        'completed',
                        -20,
                        'none',
                        'Gewünschte Tätigkeitsbereiche und Lernziele festlegen.',
                        [
                            'Interessengebiete definieren',
                            'Lernziele formulieren',
                        ],
                    ],
                    [
                        'Bewerbungsfoto erstellen',
                        'completed',
                        -16,
                        'none',
                        'Ein geeignetes Foto für die Bewerbungsunterlagen vorbereiten.',
                        [],
                    ],
                    [
                        'Zeugnisse digitalisieren',
                        'completed',
                        -12,
                        'none',
                        'Relevante Zeugnisse und Nachweise als PDF vorbereiten.',
                        [
                            'Dokumente scannen',
                            'Lesbarkeit überprüfen',
                            'Dateien sortieren',
                        ],
                    ],
                    [
                        'GitHub-Profil aktualisieren',
                        'completed',
                        -8,
                        'none',
                        'Profilbeschreibung und öffentliche Projekte aktualisieren.',
                        [
                            'Profilbeschreibung aktualisieren',
                            'Projekte überprüfen',
                        ],
                    ],
                    [
                        'Bewerbungsvorlage erstellen',
                        'completed',
                        -4,
                        'none',
                        'Eine wiederverwendbare Struktur für Bewerbungsunterlagen erstellen.',
                        [
                            'Dokumentvorlage erstellen',
                            'Formatierung vereinheitlichen',
                            'PDF-Export überprüfen',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Nicht weiterverfolgt',
                'force_status' => 'closed_incomplete',
                'tasks' => [
                    [
                        'Bewerbung bei Beispielunternehmen A',
                        'closed_incomplete',
                        null,
                        'none',
                        'Begründung: Das Unternehmen bietet im gewünschten Zeitraum keine Praktikumsplätze an.',
                        [],
                    ],
                    [
                        'Praktikumsangebot außerhalb Hamburgs prüfen',
                        'closed_incomplete',
                        null,
                        'none',
                        'Begründung: Die tägliche Anfahrt wäre zu lang und eine geeignete Unterkunft steht nicht zur Verfügung.',
                        [],
                    ],
                ],
            ],
        ];
    }
}
