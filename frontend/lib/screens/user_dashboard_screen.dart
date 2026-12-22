import 'package:material_ui/material_ui.dart';
import 'package:http/http.dart' as http;

import 'dart:convert';

import 'package:fl_chart/fl_chart.dart';

import '../widgets/roadmap_dialog.dart';
import '../config/server_config.dart';
import '../services/auth_service.dart';
import '../widgets/app_navigation_bar.dart'; // Für die einheitliche Navigation

// ============================================================================
// HAUPT-WIDGET
// ============================================================================
class UserDashboardScreen extends StatefulWidget {
  const UserDashboardScreen({super.key});

  @override
  State<UserDashboardScreen> createState() => _UserDashboardScreenState();
}

// ============================================================================
// STATE-KLASSE (enthält alle Methoden des Dashboards)
// ============================================================================
class _UserDashboardScreenState extends State<UserDashboardScreen> {
  bool _isLoading = true;
  List<dynamic> _tasks = [];
  List<dynamic> _projects = [];
  List<dynamic> _groups = [];
  int? _currentUserId;

  // Filter-Variablen
  int? _selectedProjectId;
  int? _selectedGroupId;
  bool _showOnlyMyTasks = false;

  @override
  void initState() {
    super.initState();
    _initDashboard();
  }

  Future<void> _initDashboard() async {
    _currentUserId = await AuthService.getCurrentUserId();
    await _fetchDashboardData();
  }

  Future<void> _fetchDashboardData({bool background = false}) async {
    if (!mounted) return;

    if (!background) {
      setState(() => _isLoading = true);
    }

    try {
      final headers = await AuthService.getHeaders();

      final response = await http
          .get(
            Uri.parse('$serverBaseUrl/api/dashboard/tasks'),
            headers: headers,
          )
          .timeout(const Duration(seconds: 15));

      if (!mounted) return;

      if (response.statusCode == 200) {
        final data = jsonDecode(response.body);

        setState(() {
          _tasks = data['tasks'] ?? [];
          _projects = data['projects'] ?? [];
          _groups = data['groups'] ?? [];

          if (!_projects.any(
            (project) => project['id'] == _selectedProjectId,
          )) {
            _selectedProjectId = null;
          }

          if (!_groups.any((group) => group['id'] == _selectedGroupId)) {
            _selectedGroupId = null;
          }
        });
      } else {
        if (response.statusCode == 401 || response.statusCode == 403) {
          setState(() {
            _tasks = [];
            _projects = [];
            _groups = [];
            _selectedProjectId = null;
            _selectedGroupId = null;
          });
        }

        debugPrint(
          'Dashboard konnte nicht geladen werden: '
          '${response.statusCode}',
        );
      }
    } catch (e) {
      debugPrint('Fehler beim Laden des Dashboards: $e');
    } finally {
      if (mounted && _isLoading) {
        setState(() => _isLoading = false);
      }
    }
  }

  // Filter-Logik
  List<dynamic> get _filteredTasks {
    return _tasks.where((task) {
      final project = task['container']?['project'];
      final projectId = project?['id'];
      final groupId = project?['group']?['id'];
      final assignedUserId = task['assigned_user_id'];

      bool matchesProject =
          _selectedProjectId == null || projectId == _selectedProjectId;
      bool matchesGroup =
          _selectedGroupId == null || groupId == _selectedGroupId;
      bool matchesMe = !_showOnlyMyTasks || assignedUserId == _currentUserId;

      return matchesProject && matchesGroup && matchesMe;
    }).toList();
  }

  // Statistiken basierend auf den gefilterten Tasks
  Map<String, int> get _filteredStats {
    final filtered = _filteredTasks;
    final now = DateTime.now();
    return {
      'total': filtered.length,
      'completed': filtered.where((t) => t['status'] == 'completed').length,
      'pending': filtered.where((t) => t['status'] != 'completed').length,
      'overdue': filtered.where((t) {
        if (t['status'] == 'completed' || t['due_at'] == null) return false;
        return DateTime.parse(t['due_at']).isBefore(now);
      }).length,
    };
  }

  // --- DESIGN BAUSTEINE ---
  Widget _buildStatCard(
    String title,
    int value,
    IconData icon,
    Color color, {
    VoidCallback? onTap,
  }) {
    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: Colors.grey.shade200),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    title,
                    style: TextStyle(
                      color: Colors.grey.shade600,
                      fontWeight: FontWeight.w600,
                      fontSize: 13,
                    ),
                  ),
                  Icon(icon, color: color, size: 20),
                ],
              ),
              const SizedBox(height: 12),
              Text(
                '$value',
                style: TextStyle(
                  fontSize: 28,
                  fontWeight: FontWeight.bold,
                  color: color,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildDropdown({
    required String label,
    required int? value,
    required List<dynamic> items,
    required Function(int?) onChanged,
  }) {
    return Expanded(
      child: DropdownButtonFormField<int?>(
        initialValue: value,
        decoration: InputDecoration(
          labelText: label,
          filled: true,
          fillColor: Colors.white,
          contentPadding: const EdgeInsets.symmetric(
            horizontal: 12,
            vertical: 14,
          ),
          border: OutlineInputBorder(
            borderRadius: BorderRadius.circular(12),
            borderSide: BorderSide(color: Colors.grey.shade300),
          ),
          enabledBorder: OutlineInputBorder(
            borderRadius: BorderRadius.circular(12),
            borderSide: BorderSide(color: Colors.grey.shade300),
          ),
        ),
        items: [
          const DropdownMenuItem<int?>(value: null, child: Text('Alle')),
          ...items.map(
            (item) => DropdownMenuItem<int?>(
              value: item['id'],
              child: Text(item['name'] ?? '', overflow: TextOverflow.ellipsis),
            ),
          ),
        ],
        onChanged: onChanged,
      ),
    );
  }

  // ==================== POPUP 1: GESAMT (TORTEN-DIAGRAMM) ====================
  void _showTotalPieChart() {
    final stats = _filteredStats;
    final pendingNotOverdue = stats['pending']! - stats['overdue']!;
    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: const Text(
          'Aufgaben-Verteilung',
          style: TextStyle(fontWeight: FontWeight.bold),
        ),
        content: SizedBox(
          width: 400,
          height: 300,
          child: PieChart(
            PieChartData(
              sectionsSpace: 2,
              centerSpaceRadius: 60,
              sections: [
                PieChartSectionData(
                  value: stats['completed']!.toDouble(),
                  color: Colors.green,
                  title: '${stats['completed']}',
                  radius: 50,
                  titleStyle: const TextStyle(
                    fontWeight: FontWeight.bold,
                    color: Colors.white,
                  ),
                ),
                PieChartSectionData(
                  value: pendingNotOverdue.toDouble(),
                  color: Colors.orange,
                  title: '$pendingNotOverdue',
                  radius: 50,
                  titleStyle: const TextStyle(
                    fontWeight: FontWeight.bold,
                    color: Colors.white,
                  ),
                ),
                PieChartSectionData(
                  value: stats['overdue']!.toDouble(),
                  color: Colors.red,
                  title: '${stats['overdue']}',
                  radius: 50,
                  titleStyle: const TextStyle(
                    fontWeight: FontWeight.bold,
                    color: Colors.white,
                  ),
                ),
              ],
            ),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Schließen'),
          ),
        ],
      ),
    );
  }

  // ==================== POPUP: ERLEDIGT (LINIEN-DIAGRAMM) ====================
  void _showCompletedLineChart() {
    String timeRange = 'today';

    showDialog(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setStateDialog) {
          final chartData = _calculateChartData(timeRange);

          // Beschriftungs-Abstand je Ansicht
          final double labelInterval = switch (timeRange) {
            'month' => 5,
            _ => 1,
          };

          return AlertDialog(
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(16),
            ),
            title: const Text(
              'Erledigte Aufgaben (Verlauf)',
              style: TextStyle(fontWeight: FontWeight.bold),
            ),
            content: SizedBox(
              width: 600,
              height: 380,
              child: Column(
                children: [
                  SegmentedButton<String>(
                    segments: const [
                      ButtonSegment(value: 'yesterday', label: Text('Gestern')),
                      ButtonSegment(value: 'today', label: Text('Heute')),
                      ButtonSegment(value: '7_days', label: Text('7 Tage')),
                      ButtonSegment(value: 'month', label: Text('Monat')),
                    ],
                    selected: {timeRange},
                    onSelectionChanged: (Set<String> newSelection) {
                      setStateDialog(() => timeRange = newSelection.first);
                    },
                  ),
                  const SizedBox(height: 24),
                  Expanded(
                    child: LineChart(
                      LineChartData(
                        gridData: FlGridData(
                          show: true,
                          drawVerticalLine: false,
                        ),
                        titlesData: FlTitlesData(
                          leftTitles: AxisTitles(
                            sideTitles: SideTitles(
                              showTitles: true,
                              reservedSize: 28,
                              interval: 1,
                              getTitlesWidget: (value, meta) {
                                // nur ganze Zahlen anzeigen
                                if (value != value.roundToDouble()) {
                                  return const SizedBox.shrink();
                                }
                                return Text(
                                  value.toInt().toString(),
                                  style: const TextStyle(
                                    fontSize: 10,
                                    color: Colors.grey,
                                  ),
                                );
                              },
                            ),
                          ),
                          topTitles: const AxisTitles(
                            sideTitles: SideTitles(showTitles: false),
                          ),
                          rightTitles: const AxisTitles(
                            sideTitles: SideTitles(showTitles: false),
                          ),
                          bottomTitles: AxisTitles(
                            sideTitles: SideTitles(
                              showTitles: true,
                              reservedSize: 32,
                              interval: labelInterval,
                              getTitlesWidget: (value, meta) {
                                int idx = value.toInt();
                                if (idx >= 0 && idx < chartData.length) {
                                  return Padding(
                                    padding: const EdgeInsets.only(top: 8.0),
                                    child: Text(
                                      chartData[idx]['label'],
                                      style: const TextStyle(fontSize: 10),
                                    ),
                                  );
                                }
                                return const SizedBox.shrink();
                              },
                            ),
                          ),
                        ),
                        borderData: FlBorderData(
                          show: true,
                          border: Border.all(color: Colors.grey.shade300),
                        ),
                        minY: 0,
                        lineBarsData: [
                          LineChartBarData(
                            spots: chartData.asMap().entries.map((entry) {
                              double value = (entry.value['value'] ?? 0)
                                  .toDouble();
                              return FlSpot(entry.key.toDouble(), value);
                            }).toList(),
                            isCurved: true,
                            color: Colors.green,
                            barWidth: 3,
                            isStrokeCapRound: true,
                            dotData: const FlDotData(show: true),
                            belowBarData: BarAreaData(
                              show: true,
                              color: Colors.green.withValues(alpha: 0.15),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(context),
                child: const Text('Schließen'),
              ),
            ],
          );
        },
      ),
    );
  }

  List<Map<String, dynamic>> _calculateChartData(String range) {
    final now = DateTime.now();
    final completedTasks = _filteredTasks
        .where((t) => t['status'] == 'completed')
        .toList();

    // Erledigt-Zeitpunkt in lokaler Zeit (sonst stimmen Stunden/Tage bei UTC nicht)
    DateTime? completedAt(dynamic t) {
      final raw = t['updated_at'];
      return raw == null ? null : DateTime.parse(raw).toLocal();
    }

    bool sameDay(DateTime a, DateTime b) =>
        a.year == b.year && a.month == b.month && a.day == b.day;

    // Stunden-Verlauf (0-23 Uhr) für einen Tag
    List<Map<String, dynamic>> hourly(DateTime day) {
      final hours = List<int>.filled(24, 0);
      for (final t in completedTasks) {
        final d = completedAt(t);
        if (d != null && sameDay(d, day)) hours[d.hour]++;
      }
      return List.generate(
        24,
        (i) => {'label': i % 4 == 0 ? '$i:00' : '', 'value': hours[i]},
      );
    }

    // Tages-Verlauf: daysBack Tage zurück bis heute
    List<Map<String, dynamic>> daily(int daysBack) {
      return List.generate(daysBack + 1, (i) {
        final day = DateTime(now.year, now.month, now.day - (daysBack - i));
        final count = completedTasks.where((t) {
          final d = completedAt(t);
          return d != null && sameDay(d, day);
        }).length;
        return {'label': '${day.day}.${day.month}.', 'value': count};
      });
    }

    switch (range) {
      case 'yesterday':
        return hourly(DateTime(now.year, now.month, now.day - 1));
      case 'today':
        return hourly(DateTime(now.year, now.month, now.day));
      case '7_days':
        return daily(6);
      case 'month':
        return daily(29); // immer 30 Tage zurück, 31 Punkte inkl. heute
      default:
        return [];
    }
  }

  Widget _buildTimeline() {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);

    final timelineTasks = _filteredTasks.where((task) {
      final dateStr = task['planned_end_at'] ?? task['due_at'];
      if (dateStr == null) return false;

      final date = DateTime.parse(dateStr);
      return date.isAfter(today.subtract(const Duration(days: 1)));
    }).toList();

    if (timelineTasks.isEmpty) {
      return const Padding(
        padding: EdgeInsets.all(32.0),
        child: Center(
          child: Text(
            'Keine geplanten Aufgaben in der Zukunft.',
            style: TextStyle(color: Colors.grey),
          ),
        ),
      );
    }

    Map<DateTime, List<dynamic>> groupedTasks = {};

    for (var task in timelineTasks) {
      final dateStr = task['planned_end_at'] ?? task['due_at'];
      final date = DateTime.parse(dateStr);
      final dayOnly = DateTime(date.year, date.month, date.day);

      if (!groupedTasks.containsKey(dayOnly)) {
        groupedTasks[dayOnly] = [];
      }
      groupedTasks[dayOnly]!.add(task);
    }

    final sortedDates = groupedTasks.keys.toList()
      ..sort((a, b) => a.compareTo(b));

    return ListView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      itemCount: sortedDates.length,
      itemBuilder: (context, index) {
        final date = sortedDates[index];
        final tasksForDate = groupedTasks[date]!;
        final dateLabel =
            "${date.day.toString().padLeft(2, '0')}.${date.month.toString().padLeft(2, '0')}.${date.year}";

        return Padding(
          padding: const EdgeInsets.only(bottom: 16.0),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(
                    Icons.calendar_today,
                    size: 16,
                    color: Colors.blue,
                  ),
                  const SizedBox(width: 8),
                  Text(
                    dateLabel,
                    style: const TextStyle(
                      fontWeight: FontWeight.bold,
                      fontSize: 15,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(child: Divider(color: Colors.grey.shade300)),
                ],
              ),
              const SizedBox(height: 8),
              ...tasksForDate.map((task) {
                final dueDate = task['due_at'] != null
                    ? DateTime.parse(task['due_at'])
                    : null;
                final isOverdue =
                    dueDate != null &&
                    dueDate.isBefore(now) &&
                    task['status'] != 'completed';

                return Card(
                  elevation: 0,
                  margin: const EdgeInsets.only(bottom: 8, left: 24),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                    side: BorderSide(color: Colors.grey.shade200),
                  ),
                  child: ListTile(
                    contentPadding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 4,
                    ),
                    leading: Container(
                      width: 4,
                      height: 40,
                      decoration: BoxDecoration(
                        color: isOverdue ? Colors.red : Colors.blue,
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),
                    title: Text(
                      task['title'] ?? 'Aufgabe',
                      style: const TextStyle(
                        fontWeight: FontWeight.w600,
                        fontSize: 14,
                      ),
                    ),
                    subtitle: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          task['container']?['project']?['name'] ?? 'Unbekannt',
                          style: const TextStyle(fontSize: 11),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'Bis: $dateLabel',
                          style: TextStyle(
                            fontSize: 11,
                            color: isOverdue
                                ? Colors.red
                                : Colors.grey.shade600,
                          ),
                        ),
                      ],
                    ),
                  ),
                );
              }),
            ],
          ),
        );
      },
    );
  }

  // ==================== POPUP: ROADMAP (öffnet den separaten Dialog) ====================
  void _showRoadmapChartModal() {
    if (_projects.isEmpty) return;

    final int initialProjectId = _selectedProjectId ?? _projects.first['id'];

    showDialog(
      context: context,
      builder: (context) => RoadmapDialog(
        projects: _projects,
        filteredTasks: _filteredTasks,
        initialProjectId: initialProjectId,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.grey.shade50,
      appBar: const AppNavigationBar(currentRoute: '/dashboard'),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : Center(
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 900),
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(24.0),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      // ==================== 1. FILTER ====================
                      Row(
                        children: [
                          _buildDropdown(
                            label: 'Projekt',
                            value: _selectedProjectId,
                            items: _projects,
                            onChanged: (val) =>
                                setState(() => _selectedProjectId = val),
                          ),
                          const SizedBox(width: 12),
                          _buildDropdown(
                            label: 'Gruppe',
                            value: _selectedGroupId,
                            items: _groups,
                            onChanged: (val) =>
                                setState(() => _selectedGroupId = val),
                          ),
                          const SizedBox(width: 12),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 16,
                              vertical: 4,
                            ),
                            decoration: BoxDecoration(
                              color: Colors.white,
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(color: Colors.grey.shade300),
                            ),
                            child: Row(
                              children: [
                                const Text(
                                  'Nur meine',
                                  style: TextStyle(fontWeight: FontWeight.w500),
                                ),
                                Switch(
                                  value: _showOnlyMyTasks,
                                  activeThumbColor: Colors.blue,
                                  onChanged: (val) =>
                                      setState(() => _showOnlyMyTasks = val),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 24),

                      // ==================== 2. STATISTIK KARTEN ====================
                      Row(
                        children: [
                          _buildStatCard(
                            'Gesamt',
                            _filteredStats['total']!,
                            Icons.list_alt,
                            Colors.blue,
                            onTap: _showTotalPieChart,
                          ),
                          const SizedBox(width: 12),
                          _buildStatCard(
                            'Offen',
                            _filteredStats['pending']!,
                            Icons.pending_actions,
                            Colors.orange,
                          ),
                          const SizedBox(width: 12),
                          _buildStatCard(
                            'Erledigt',
                            _filteredStats['completed']!,
                            Icons.check_circle,
                            Colors.green,
                            onTap: _showCompletedLineChart,
                          ),
                          const SizedBox(width: 12),
                          _buildStatCard(
                            'Überfällig',
                            _filteredStats['overdue']!,
                            Icons.warning_amber_rounded,
                            Colors.red,
                          ),
                        ],
                      ),
                      const SizedBox(height: 32),

                      // ==================== 3. ZEITPLAN / AUFGABEN ====================
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text(
                            'Anstehender Zeitplan & Offene Aufgaben',
                            style: TextStyle(
                              fontWeight: FontWeight.bold,
                              fontSize: 18,
                            ),
                          ),
                          ElevatedButton.icon(
                            onPressed: _showRoadmapChartModal,
                            icon: const Icon(Icons.timeline, size: 18),
                            label: const Text('Roadmap-Ansicht'),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: Colors.blue.shade50,
                              foregroundColor: Colors.blue.shade800,
                              elevation: 0,
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(12),
                              ),
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      _buildTimeline(),
                    ],
                  ),
                ),
              ),
            ),
    );
  }
}
