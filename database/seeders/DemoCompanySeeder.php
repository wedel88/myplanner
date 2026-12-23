<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoCompanySeeder extends Seeder
{
    private array $users = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'Demo data is only allowed in local and testing environments.'
            );
        }

        $this->call(DemoUsersSeeder::class);

        DB::transaction(function (): void {
            foreach (['alex', 'sarah', 'daniel', 'laura', 'michael'] as $name) {
                $this->users[$name] = User::where(
                    'email',
                    $name.'@myplanner.example'
                )->firstOrFail();
            }

            $group = $this->createGroup();

            $this->createProject(
                $group,
                'Firmengründung & Launch',
                'Planung und Aufbau eines digitalen Reiseführers für Hamburg.',
                0,
                90,
                $this->launchTasks()
            );

            $this->createProject(
                $group,
                'Operatives Tagesgeschäft',
                'Organisation, Produktpflege und regelmäßige Betriebsaufgaben.',
                1,
                null,
                $this->operationsTasks()
            );

            $this->createProject(
                $group,
                'Marketing & Wachstum',
                'Bekanntheit steigern und neue Kunden sowie Partner gewinnen.',
                2,
                120,
                $this->marketingTasks()
            );
        });
    }

    private function createGroup(): Group
    {
        $group = Group::firstOrCreate(
            [
                'name' => 'Tourist Guide Hamburg UG',
                'created_by_user_id' => $this->users['alex']->id,
            ],
            [
                'description' => 'Fiktives Unternehmen für digitale Stadtführungen und touristische Angebote in Hamburg.',
            ]
        );

        $members = [
            'alex' => 'admin',
            'sarah' => 'product_owner',
            'daniel' => 'member',
            'laura' => 'member',
            'michael' => 'member',
        ];

        foreach ($members as $name => $role) {
            $userId = $this->users[$name]->id;

            if (! $group->users()->where('users.id', $userId)->exists()) {
                $group->users()->attach($userId, [
                    'role' => $role,
                ]);
            }
        }

        return $group;
    }

    private function createProject(
        Group $group,
        string $name,
        string $description,
        int $position,
        ?int $deadline,
        array $tasks
    ): void {
        $project = Project::firstOrCreate(
            [
                'group_id' => $group->id,
                'name' => $name,
            ],
            [
                'user_id' => $this->users['alex']->id,
                'description' => $description,
                'sort_order' => $position,
                'is_archived' => false,
                'is_template' => false,
                'due_at' => $deadline === null
                    ? null
                    : now()->addDays($deadline)->endOfDay(),
            ]
        );

        $columns = [
            'Backlog' => null,
            'Offen' => 'open',
            'In Bearbeitung' => 'in_progress',
            'Erledigt' => 'completed',
        ];

        $containers = [];

        foreach ($columns as $column => $status) {
            $containers[$column] = $project->containers()->firstOrCreate(
                ['name' => $column],
                [
                    'position' => count($containers),
                    'force_status' => $status,
                ]
            );
        }

        foreach ($tasks as $position => $data) {
            $this->createTask($project, $containers, $data, $position);
        }

        $project->comments()->firstOrCreate(
            [
                'user_id' => $this->users['sarah']->id,
                'content' => 'Bitte aktualisiert regelmäßig den Status eurer Aufgaben.',
            ]
        );

        $project->comments()->firstOrCreate(
            [
                'user_id' => $this->users['alex']->id,
                'content' => 'Wichtige Entscheidungen und offene Fragen sammeln wir hier.',
            ]
        );
    }

    private function createTask(
        Project $project,
        array $containers,
        array $data,
        int $position
    ): void {
        [
            $title,
            $column,
            $assignee,
            $dueDays,
        ] = $data;

        $recurrence = $data[4] ?? 'none';
        $subtasks = $data[5] ?? [];
        $description = $data[6] ?? null;

        $container = $containers[$column];

        $status = match ($column) {
            'In Bearbeitung' => 'in_progress',
            'Erledigt' => 'completed',
            default => 'open',
        };

        // Search the entire project, including moved tasks.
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

        $dueAt = $isRecurring
            ? null
            : $scheduledAt;

        $task = $container->tasks()->create([
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'is_ready' => $status === 'completed',
            'assigned_user_id' => $assignee === null
                ? null
                : $this->users[$assignee]->id,
            'position' => $position,

            'planned_start_at' => $isRecurring
                ? $scheduledAt?->copy()->utc()
                : $scheduledAt?->copy()->subDays(3)->utc(),

            'due_at' => $dueAt?->copy()->utc(),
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

        if ($status === 'completed') {
            $task->created_at = now()->subDays(30)->utc();
            $task->updated_at = $dueAt ?? now()->subDays(5)->utc();
            $task->save(['timestamps' => false]);
        }

        foreach ($subtasks as $index => $subtaskTitle) {
            $subtask = $task->subtasks()->make([
                'title' => $subtaskTitle,
                'is_completed' => $status === 'completed'
                    || ($status === 'in_progress' && $index === 0),
            ]);

            $subtask->position = $index;
            $subtask->save();
        }

        if ($status === 'in_progress') {
            $task->comments()->create([
                'user_id' => $this->users['sarah']->id,
                'content' => 'Bitte den aktuellen Fortschritt dokumentieren.',
            ]);
        }
    }

    private function launchTasks(): array
    {
        return [
            ['Geschäftsidee definieren', 'Erledigt', 'alex', -25],
            ['Zielgruppe analysieren', 'Erledigt', 'sarah', -23],
            ['Wettbewerbsanalyse erstellen', 'Erledigt', 'laura', -20],
            ['Unternehmensnamen festlegen', 'Erledigt', 'alex', -18],
            [
                'Businessplan erstellen',
                'Erledigt',
                'alex',
                -15,
                'none',
                [
                    'Geschäftsmodell beschreiben',
                    'Kosten kalkulieren',
                    'Umsatzplanung erstellen',
                ],
            ],
            ['Gesellschaftsvertrag vorbereiten', 'Erledigt', 'alex', -12],
            ['Notartermin organisieren', 'Erledigt', 'michael', -10],
            ['Geschäftskonto eröffnen', 'Erledigt', 'alex', -7],
            ['Gewerbeanmeldung vorbereiten', 'In Bearbeitung', 'michael', -2],
            ['Finanzierungsplan aktualisieren', 'In Bearbeitung', 'alex', 4],
            [
                'Produktanforderungen definieren',
                'In Bearbeitung',
                'sarah',
                5,
                'none',
                [
                    'Zielgruppe beschreiben',
                    'Kernfunktionen festlegen',
                    'Anforderungen priorisieren',
                ],
            ],
            [
                'App-Prototyp erstellen',
                'In Bearbeitung',
                'daniel',
                12,
                'none',
                [
                    'Navigation entwerfen',
                    'Startseite erstellen',
                    'Stadtführungsansicht erstellen',
                    'Prototyp testen',
                ],
            ],
            ['Corporate Design entwickeln', 'In Bearbeitung', 'laura', 8],
            ['Datenschutzkonzept erstellen', 'Offen', 'alex', 14],
            ['Technische Infrastruktur einrichten', 'Offen', 'daniel', 15],
            ['Touristische Inhalte recherchieren', 'Offen', 'michael', 18],
            ['Erste Stadtführung konzipieren', 'Offen', 'sarah', 21],
            ['Buchungssystem evaluieren', 'Offen', 'daniel', 25],
            ['Partnerunternehmen kontaktieren', 'Offen', 'laura', 28],
            ['Preismodell entwickeln', 'Offen', 'alex', 30],
            ['Beta-Test organisieren', 'Backlog', 'sarah', 45],
            ['Feedback der Testnutzer auswerten', 'Backlog', null, 55],
            ['App-Store-Materialien erstellen', 'Backlog', 'laura', 65],
            ['Launch-Veranstaltung planen', 'Backlog', 'michael', 75],
            ['Produkt offiziell veröffentlichen', 'Backlog', 'alex', 90],
        ];
    }

    private function operationsTasks(): array
    {
        return [
            ['Support-Anfragen prüfen', 'Offen', 'michael', 0, 'daily'],
            ['Neue Buchungen überprüfen', 'Offen', 'michael', 0, 'daily'],
            ['Systemstatus kontrollieren', 'Offen', 'daniel', 0, 'daily'],
            ['Kundenfeedback auswerten', 'Offen', 'sarah', 0, 'daily'],
            ['Offene E-Mails bearbeiten', 'Offen', 'laura', 0, 'daily'],
            [
                'Wöchentlichen Teambericht erstellen',
                'Offen',
                'sarah',
                5,
                'weekly',
                [
                    'Fortschritt zusammentragen',
                    'Offene Probleme dokumentieren',
                    'Nächste Schritte festlegen',
                ],
            ],
            ['Teammeeting vorbereiten', 'Offen', 'alex', 3, 'weekly'],
            ['Datensicherung überprüfen', 'Offen', 'daniel', 6, 'weekly'],
            ['Buchhaltung aktualisieren', 'Offen', 'alex', 10, 'monthly'],
            ['Monatsstatistik erstellen', 'Offen', 'sarah', 15, 'monthly'],
            ['Serverkosten überprüfen', 'Offen', 'daniel', 20, 'monthly'],
            ['Support-Prozess dokumentieren', 'Erledigt', 'michael', -22],
            ['Interne Checklisten erstellen', 'Erledigt', 'sarah', -18],
            ['Monitoring einrichten', 'Erledigt', 'daniel', -14],
            ['Kundenkontakt vorbereiten', 'Erledigt', 'laura', -9],
            ['Fehler im Buchungsablauf untersuchen', 'In Bearbeitung', 'daniel', -3],
            ['Neue Tourdaten einpflegen', 'In Bearbeitung', 'michael', 2],
            ['Häufige Kundenfragen sammeln', 'In Bearbeitung', 'sarah', 4],
            ['Partnerdaten aktualisieren', 'In Bearbeitung', 'laura', 6],
            ['Notfallplan erstellen', 'Offen', 'alex', 12],
            ['Support-Dokumentation verbessern', 'Backlog', null, null],
            ['Interne Abläufe optimieren', 'Backlog', null, null],
            ['Neue Zahlungsmethoden evaluieren', 'Backlog', 'daniel', 35],
            ['Qualitätsstandards definieren', 'Backlog', 'sarah', 40],
            ['Automatisierungsmöglichkeiten prüfen', 'Backlog', null, 45],
        ];
    }

    private function marketingTasks(): array
    {
        return [
            ['Marketingstrategie entwickeln', 'Erledigt', 'laura', -24],
            ['Zielgruppenprofile erstellen', 'Erledigt', 'laura', -21],
            ['Social-Media-Kanäle vorbereiten', 'Erledigt', 'laura', -16],
            ['Logo-Varianten abstimmen', 'Erledigt', 'sarah', -11],
            ['Redaktionsplan erstellen', 'Erledigt', 'laura', -5],
            [
                'Landingpage gestalten',
                'In Bearbeitung',
                'daniel',
                7,
                'none',
                [
                    'Seitenstruktur festlegen',
                    'Texte erstellen',
                    'Mobile Darstellung testen',
                ],
            ],
            ['Newsletter-Konzept entwickeln', 'In Bearbeitung', 'laura', 10],
            ['Kooperationspartner recherchieren', 'In Bearbeitung', 'michael', 8],
            ['Suchmaschinenoptimierung vorbereiten', 'In Bearbeitung', 'daniel', 14],
            ['Social-Media-Kommentare prüfen', 'Offen', 'laura', 0, 'daily'],
            ['Neue Inhalte veröffentlichen', 'Offen', 'laura', 3, 'weekly'],
            ['Kampagnenergebnisse analysieren', 'Offen', 'laura', 6, 'weekly'],
            ['Marketingbudget überprüfen', 'Offen', 'alex', 15, 'monthly'],
            ['Werbematerialien entwerfen', 'Offen', 'laura', 20],
            ['Pressemitteilung vorbereiten', 'Offen', 'laura', 25],
            [
                'Tourismusmesse recherchieren',
                'Offen',
                'michael',
                30,
                'none',
                [
                    'Veranstaltungen recherchieren',
                    'Teilnahmekosten vergleichen',
                    'Veranstaltungsort dokumentieren',
                ],
                'Geeignete Fachmessen und mögliche Veranstaltungsorte in Hamburg recherchieren.',
            ],
            ['Influencer-Kooperationen evaluieren', 'Backlog', null, 45],
            ['Empfehlungsprogramm entwickeln', 'Backlog', 'sarah', 60],
            ['Mehrsprachige Kampagnen planen', 'Backlog', null, 90],
            ['Marketingstrategie auswerten', 'Backlog', 'alex', 120],
        ];
    }
}
