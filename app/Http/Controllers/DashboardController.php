<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $projects = Project::accessibleBy($user)
            ->with('group')
            ->get();

        $groups = $user->groups()->get();

        $tasks = Task::accessibleBy($user)
            ->with([
                'container.project.group',
                'subtasks',
                'assignedUser',
            ])
            ->orderBy('due_at')
            ->get();

        $now = Carbon::now();

        $stats = [
            'total' => $tasks->count(),

            'completed' => $tasks
                ->where('status', Task::STATUS_COMPLETED)
                ->count(),

            // Offene Aufgaben einschließlich laufender
            // und überfälliger Aufgaben.
            'pending' => $tasks->whereIn('status', [
                Task::STATUS_OPEN,
                Task::STATUS_IN_PROGRESS,
                Task::STATUS_OVERDUE,
            ])->count(),

            'open' => $tasks
                ->where('status', Task::STATUS_OPEN)
                ->count(),

            'in_progress' => $tasks
                ->where('status', Task::STATUS_IN_PROGRESS)
                ->count(),

            // Verwendet den gespeicherten Lifecycle-Status
            // statt einer erneuten Deadline-Berechnung.
            'overdue' => $tasks
                ->where('status', Task::STATUS_OVERDUE)
                ->count(),

            // Bewusst abgebrochene Aufgaben separat auswerten.
            'cancelled' => $tasks
                ->where('status', Task::STATUS_CANCELLED)
                ->count(),

            'completed_today' => $tasks->filter(function ($task) use ($now) {
                return $task->status === Task::STATUS_COMPLETED
                    && $task->updated_at
                    && $task->updated_at->lte($now)
                    && $task->updated_at->isSameDay($now);
            })->count(),

            'completed_week' => $tasks->filter(function ($task) use ($now) {
                return $task->status === Task::STATUS_COMPLETED
                    && $task->updated_at
                    && $task->updated_at
                        ->gte($now->copy()->subDays(6)->startOfDay())
                    && $task->updated_at->lte($now);
            })->count(),

            'completed_month' => $tasks->filter(function ($task) use ($now) {
                return $task->status === Task::STATUS_COMPLETED
                    && $task->updated_at
                    && $task->updated_at->lte($now)
                    && $task->updated_at->isSameMonth($now);
            })->count(),
        ];

        return response()->json([
            'stats' => $stats,
            'tasks' => $tasks,
            'projects' => $projects,
            'groups' => $groups,
        ]);
    }

    public function chartData(Request $request)
    {
        $validated = $request->validate([
            'range' => [
                'sometimes',
                'string',
                Rule::in([
                    'yesterday',
                    'today',
                    '7_days',
                    'month',
                ]),
            ],
        ]);

        $user = $request->user();
        $range = $validated['range'] ?? '7_days';
        $now = Carbon::now();

        $hourly = in_array($range, ['today', 'yesterday'], true);

        $start = match ($range) {
            'yesterday' => $now->copy()->subDay()->startOfDay(),
            'today' => $now->copy()->startOfDay(),
            '7_days' => $now->copy()->subDays(6)->startOfDay(),
            'month' => $now->copy()->subDays(29)->startOfDay(),
        };

        $periods = match ($range) {
            'yesterday', 'today' => 24,
            '7_days' => 7,
            'month' => 30,
        };

        $end = $hourly
            ? $start->copy()->addDay()
            : $start->copy()->addDays($periods);

        $timestamps = Task::accessibleBy($user)
            ->where('status', Task::STATUS_COMPLETED)
            ->where('updated_at', '>=', $start)
            ->where('updated_at', '<', $end)
            ->where('updated_at', '<=', $now)
            ->pluck('updated_at');

        $format = $hourly ? 'Y-m-d H' : 'Y-m-d';

        $counts = $timestamps->countBy(
            fn ($timestamp) => Carbon::parse($timestamp)->format($format)
        );

        $data = [];

        for ($i = 0; $i < $periods; $i++) {
            $date = $hourly
                ? $start->copy()->addHours($i)
                : $start->copy()->addDays($i);

            $data[] = [
                'label' => $hourly
                    ? $date->format('H:00')
                    : $date->format('d.m.'),

                'value' => $counts->get(
                    $date->format($format),
                    0
                ),
            ];
        }

        return response()->json($data);
    }
}
