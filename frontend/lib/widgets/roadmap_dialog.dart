import 'package:material_ui/material_ui.dart';

// ============================================================================
// 🆕 ROADMAP-DIALOG – Eigenständiges StatefulWidget auf Datei-Ebene
// (NICHT in _UserDashboardScreenState verschachteln!)
// ============================================================================
class RoadmapDialog extends StatefulWidget {
  final List<dynamic> projects;
  final List<dynamic> filteredTasks;
  final int initialProjectId;

  const RoadmapDialog({
    super.key,
    required this.projects,
    required this.filteredTasks,
    required this.initialProjectId,
  });

  @override
  State<RoadmapDialog> createState() => _RoadmapDialogState();
}

class _RoadmapDialogState extends State<RoadmapDialog> {
  late int _selectedProjectId;
  int _visibleMonths = 6;

  late final ScrollController _horizontalController;
  late final ScrollController _verticalController;

  @override
  void initState() {
    super.initState();
    _selectedProjectId = widget.initialProjectId;
    _horizontalController = ScrollController();
    _verticalController = ScrollController();
  }

  @override
  void dispose() {
    _horizontalController.dispose();
    _verticalController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final projectTasks = widget.filteredTasks.where((task) {
      return task['container']?['project']?['id'] == _selectedProjectId;
    }).toList();

    final currentProject = widget.projects.firstWhere(
      (p) => p['id'] == _selectedProjectId,
      orElse: () => {'name': 'Projekt'},
    );

    // ---- 1. ZEITRAUM DYNAMISCH ----
    DateTime earliestDate = DateTime.now();
    DateTime latestDate = DateTime.now().add(const Duration(days: 365));

    if (projectTasks.isNotEmpty) {
      for (var task in projectTasks) {
        final startStr = task['planned_start_at'] ?? task['created_at'];
        final endStr = task['planned_end_at'] ?? task['due_at'];
        if (startStr != null) {
          final d = DateTime.parse(startStr);
          if (d.isBefore(earliestDate)) earliestDate = d;
        }
        if (endStr != null) {
          final d = DateTime.parse(endStr);
          if (d.isAfter(latestDate)) latestDate = d;
        }
      }
    }

    final timelineStart = DateTime(earliestDate.year, earliestDate.month, 1);
    final endMonthTarget = DateTime(latestDate.year, latestDate.month + 1, 1);
    int totalMonths = endMonthTarget.difference(timelineStart).inDays ~/ 30;
    if (totalMonths < 6) totalMonths = 6;

    // ---- 2. MONATBREITE ----
    const double viewportWidth = 820.0;
    final double monthWidth = viewportWidth / _visibleMonths;
    final double timelineWidth = totalMonths * monthWidth;
    final double dayPx = monthWidth / 30.0;
    final now = DateTime.now();

    // ---- 3. HINTERGRUND-LINIEN ----
    final List<Widget> backgroundLines = [];
    final int totalDays = totalMonths * 30;
    for (int day = 0; day <= totalDays; day += 7) {
      final double x = day * dayPx;
      if (x > timelineWidth) break;
      backgroundLines.add(
        Positioned(
          left: x,
          top: 0,
          bottom: 0,
          child: Container(width: 0.5, color: Colors.grey.shade200),
        ),
      );
    }
    for (int m = 0; m <= totalMonths; m++) {
      final double x = m * monthWidth;
      backgroundLines.add(
        Positioned(
          left: x,
          top: 0,
          bottom: 0,
          child: Container(width: 1.0, color: Colors.grey.shade300),
        ),
      );
    }

    return AlertDialog(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      contentPadding: const EdgeInsets.all(24),
      title: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Expanded(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.center,
              children: [
                Container(
                  padding: const EdgeInsets.all(8),
                  decoration: BoxDecoration(
                    color: Colors.blue.shade50,
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Icon(
                    Icons.auto_graph_rounded,
                    color: Colors.blue.shade700,
                    size: 22,
                  ),
                ),
                const SizedBox(width: 12),
                const Text(
                  'Projekt Roadmap',
                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
                ),
                const SizedBox(width: 16),
                SizedBox(
                  width: 200,
                  height: 44,
                  child: DropdownButtonFormField<int>(
                    initialValue: _selectedProjectId,
                    isExpanded: true,
                    decoration: InputDecoration(
                      isDense: true,
                      contentPadding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 8,
                      ),
                      filled: true,
                      fillColor: Colors.grey.shade100,
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(10),
                        borderSide: BorderSide.none,
                      ),
                    ),
                    items: widget.projects.map((proj) {
                      return DropdownMenuItem<int>(
                        value: proj['id'],
                        child: Text(
                          proj['name'] ?? 'Projekt',
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            fontSize: 13,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      );
                    }).toList(),
                    onChanged: (newId) {
                      if (newId != null) {
                        setState(() => _selectedProjectId = newId);
                      }
                    },
                  ),
                ),
              ],
            ),
          ),
          IconButton(
            icon: const Icon(Icons.close, color: Colors.grey),
            onPressed: () => Navigator.pop(context),
          ),
        ],
      ),
      content: SizedBox(
        width: 820,
        height: 520,
        child: Column(
          children: [
            // ---- TOOLBAR ----
            Row(
              children: [
                Text(
                  'Sichtbare Monate:',
                  style: TextStyle(fontSize: 13, color: Colors.grey.shade700),
                ),
                const SizedBox(width: 12),
                _buildVisibleMonthsToggle(
                  current: _visibleMonths,
                  onChanged: (v) => setState(() => _visibleMonths = v),
                ),
                const Spacer(),
                Text(
                  '${projectTasks.length} Aufgaben · '
                  '$totalMonths Monate gesamt',
                  style: TextStyle(fontSize: 12, color: Colors.grey.shade600),
                ),
              ],
            ),
            const SizedBox(height: 16),

            // ---- TIMELINE ----
            // 🆕 Struktur mit LayoutBuilder für feste Höhe:
            //   - Beide Scrollbars: thumbVisibility: true (permanent sichtbar & ziehbar)
            //   - Horizontal-Scrollbar außen → bleibt immer am unteren Rand
            //   - Monats-Header bleibt oben beim vertikalen Scrollen
            //   - Vertical-Scrollbar innen → nur Aufgaben-Liste scrollt vertikal
            Expanded(
              child: projectTasks.isEmpty
                  ? Center(
                      child: Text(
                        'Keine Aufgaben in "${currentProject['name']}" vorhanden.',
                        style: TextStyle(
                          color: Colors.grey.shade600,
                          fontSize: 14,
                        ),
                      ),
                    )
                  : LayoutBuilder(
                      builder: (context, constraints) {
                        // Platz für die permanent sichtbaren Scrollbars
                        const double hBarSpace =
                            14.0; // unten (horizontale Scrollbar)
                        const double vBarSpace =
                            14.0; // rechts (vertikale Scrollbar)

                        // 🆕 ÄUßERE vertikale Scrollbar: sitzt am rechten Rand des
                        // SICHTBAREN Bereichs, nicht am Ende der Timeline.
                        return Scrollbar(
                          controller: _verticalController,
                          thumbVisibility: true,
                          thickness: 8,
                          radius: const Radius.circular(4),
                          notificationPredicate: (n) => n.depth == 1,
                          child: Row(
                            children: [
                              Expanded(
                                // 🆕 Horizontale Scrollbar: immer am unteren Rand sichtbar
                                child: Scrollbar(
                                  controller: _horizontalController,
                                  thumbVisibility: true,
                                  thickness: 10,
                                  radius: const Radius.circular(5),
                                  child: SingleChildScrollView(
                                    controller: _horizontalController,
                                    scrollDirection: Axis.horizontal,
                                    child: Container(
                                      width: timelineWidth,
                                      // Platz unten freihalten, damit die Scrollbar
                                      // keine Aufgaben überdeckt
                                      height: constraints.maxHeight - hBarSpace,
                                      padding: const EdgeInsets.only(top: 8),
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.stretch,
                                        children: [
                                          // ---- MONATS-HEADER (bleibt oben) ----
                                          Container(
                                            height: 42,
                                            decoration: BoxDecoration(
                                              color: Colors.grey.shade100,
                                              borderRadius:
                                                  BorderRadius.circular(12),
                                            ),
                                            child: Row(
                                              children: List.generate(totalMonths, (
                                                index,
                                              ) {
                                                final monthDate = DateTime(
                                                  timelineStart.year,
                                                  timelineStart.month + index,
                                                  1,
                                                );
                                                const monthNames = [
                                                  'Jan',
                                                  'Feb',
                                                  'Mär',
                                                  'Apr',
                                                  'Mai',
                                                  'Jun',
                                                  'Jul',
                                                  'Aug',
                                                  'Sep',
                                                  'Okt',
                                                  'Nov',
                                                  'Dez',
                                                ];
                                                final monthLabel =
                                                    '${monthNames[monthDate.month - 1]} '
                                                    '${monthDate.year}';
                                                return SizedBox(
                                                  width: monthWidth,
                                                  child: Container(
                                                    alignment: Alignment.center,
                                                    decoration: BoxDecoration(
                                                      border:
                                                          index <
                                                              totalMonths - 1
                                                          ? Border(
                                                              right: BorderSide(
                                                                color: Colors
                                                                    .grey
                                                                    .shade300,
                                                                width: 1.0,
                                                              ),
                                                            )
                                                          : null,
                                                    ),
                                                    child: Text(
                                                      monthLabel,
                                                      style: TextStyle(
                                                        fontSize: 13,
                                                        fontWeight:
                                                            FontWeight.w500,
                                                        color: Colors
                                                            .grey
                                                            .shade700,
                                                      ),
                                                    ),
                                                  ),
                                                );
                                              }),
                                            ),
                                          ),
                                          const SizedBox(height: 16),

                                          // ---- AUFGABEN-AREA ----
                                          // 🆕 KEINE eigene Scrollbar mehr hier – die
                                          // vertikale Scrollbar sitzt weiter außen.
                                          Expanded(
                                            child: SingleChildScrollView(
                                              controller: _verticalController,
                                              scrollDirection: Axis.vertical,
                                              padding: const EdgeInsets.only(
                                                bottom: 20,
                                              ),
                                              child: Stack(
                                                clipBehavior: Clip.hardEdge,
                                                children: [
                                                  ...backgroundLines,
                                                  Column(
                                                    crossAxisAlignment:
                                                        CrossAxisAlignment
                                                            .stretch,
                                                    children: projectTasks.map((
                                                      task,
                                                    ) {
                                                      final title =
                                                          task['title'] ??
                                                          'Aufgabe';
                                                      final status =
                                                          task['status'] ??
                                                          'pending';

                                                      final startStr =
                                                          task['planned_start_at'] ??
                                                          task['created_at'];
                                                      final endStr =
                                                          task['planned_end_at'] ??
                                                          task['due_at'];

                                                      DateTime startDate =
                                                          startStr != null
                                                          ? DateTime.parse(
                                                              startStr,
                                                            )
                                                          : now;
                                                      DateTime endDate =
                                                          endStr != null
                                                          ? DateTime.parse(
                                                              endStr,
                                                            )
                                                          : startDate.add(
                                                              const Duration(
                                                                days: 7,
                                                              ),
                                                            );
                                                      if (endDate.isBefore(
                                                        startDate,
                                                      )) {
                                                        endDate = startDate.add(
                                                          const Duration(
                                                            days: 3,
                                                          ),
                                                        );
                                                      }

                                                      final int daysFromStart =
                                                          startDate
                                                              .difference(
                                                                timelineStart,
                                                              )
                                                              .inDays;
                                                      int durationDays = endDate
                                                          .difference(startDate)
                                                          .inDays;
                                                      if (durationDays < 1) {
                                                        durationDays = 1;
                                                      }

                                                      final double rawBarWidth =
                                                          (durationDays * dayPx)
                                                              .clamp(
                                                                80.0,
                                                                monthWidth *
                                                                    3.0,
                                                              );
                                                      final double maxLeftPos =
                                                          (timelineWidth -
                                                                  rawBarWidth)
                                                              .clamp(
                                                                0.0,
                                                                timelineWidth,
                                                              );
                                                      final double leftPos =
                                                          (daysFromStart *
                                                                  dayPx)
                                                              .clamp(
                                                                0.0,
                                                                maxLeftPos,
                                                              );
                                                      final double barWidth =
                                                          (leftPos +
                                                                  rawBarWidth >
                                                              timelineWidth)
                                                          ? (timelineWidth -
                                                                leftPos)
                                                          : rawBarWidth;

                                                      Color mainColor =
                                                          Colors.orange;
                                                      if (status ==
                                                          'completed') {
                                                        mainColor =
                                                            Colors.green;
                                                      } else if (task['due_at'] !=
                                                              null &&
                                                          DateTime.parse(
                                                            task['due_at'],
                                                          ).isBefore(now)) {
                                                        mainColor =
                                                            Colors.redAccent;
                                                      }

                                                      final dateLabel =
                                                          '${startDate.day}.${startDate.month}.${startDate.year}'
                                                          ' – ${endDate.day}.${endDate.month}.${endDate.year}';

                                                      return Container(
                                                        margin:
                                                            const EdgeInsets.only(
                                                              bottom: 12,
                                                            ),
                                                        height: 44,
                                                        child: Stack(
                                                          clipBehavior:
                                                              Clip.hardEdge,
                                                          children: [
                                                            Positioned(
                                                              left: leftPos,
                                                              top: 2,
                                                              child: Material(
                                                                elevation: 1,
                                                                shadowColor: mainColor
                                                                    .withValues(
                                                                      alpha:
                                                                          0.2,
                                                                    ),
                                                                borderRadius:
                                                                    BorderRadius.circular(
                                                                      10,
                                                                    ),
                                                                clipBehavior: Clip
                                                                    .antiAlias,
                                                                child: Container(
                                                                  width:
                                                                      barWidth,
                                                                  height: 40,
                                                                  padding:
                                                                      const EdgeInsets.symmetric(
                                                                        horizontal:
                                                                            10,
                                                                        vertical:
                                                                            4,
                                                                      ),
                                                                  decoration: BoxDecoration(
                                                                    color: mainColor
                                                                        .withValues(
                                                                          alpha:
                                                                              0.15,
                                                                        ),
                                                                    borderRadius:
                                                                        BorderRadius.circular(
                                                                          10,
                                                                        ),
                                                                    border: Border.all(
                                                                      color: mainColor.withValues(
                                                                        alpha:
                                                                            0.6,
                                                                      ),
                                                                      width:
                                                                          1.5,
                                                                    ),
                                                                  ),
                                                                  child: Column(
                                                                    crossAxisAlignment:
                                                                        CrossAxisAlignment
                                                                            .start,
                                                                    mainAxisAlignment:
                                                                        MainAxisAlignment
                                                                            .center,
                                                                    mainAxisSize:
                                                                        MainAxisSize
                                                                            .min,
                                                                    children: [
                                                                      Text(
                                                                        title,
                                                                        style: TextStyle(
                                                                          fontWeight:
                                                                              FontWeight.bold,
                                                                          fontSize:
                                                                              11,
                                                                          color: Colors
                                                                              .grey
                                                                              .shade900,
                                                                          height:
                                                                              1.2,
                                                                        ),
                                                                        maxLines:
                                                                            1,
                                                                        overflow:
                                                                            TextOverflow.ellipsis,
                                                                      ),
                                                                      const SizedBox(
                                                                        height:
                                                                            1,
                                                                      ),
                                                                      Text(
                                                                        dateLabel,
                                                                        style: TextStyle(
                                                                          fontSize:
                                                                              9,
                                                                          color: Colors
                                                                              .grey
                                                                              .shade700,
                                                                          fontWeight:
                                                                              FontWeight.w500,
                                                                          height:
                                                                              1.2,
                                                                        ),
                                                                        maxLines:
                                                                            1,
                                                                        overflow:
                                                                            TextOverflow.ellipsis,
                                                                      ),
                                                                    ],
                                                                  ),
                                                                ),
                                                              ),
                                                            ),
                                                          ],
                                                        ),
                                                      );
                                                    }).toList(),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ),
                                ),
                              ),
                              // 🆕 Platz rechts, damit die vertikale Scrollbar nichts überdeckt
                              const SizedBox(width: vBarSpace),
                            ],
                          ),
                        );
                      },
                    ),
            ),
          ],
        ),
      ),
    );
  }

  // ============================================================================
  // Helper: Toggle für sichtbare Monate
  // ============================================================================
  Widget _buildVisibleMonthsToggle({
    required int current,
    required ValueChanged<int> onChanged,
  }) {
    const options = [1, 2, 3, 6];
    return Container(
      decoration: BoxDecoration(
        color: Colors.grey.shade100,
        borderRadius: BorderRadius.circular(8),
      ),
      padding: const EdgeInsets.all(2),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: options.map((m) {
          final isActive = m == current;
          return GestureDetector(
            onTap: () => onChanged(m),
            child: AnimatedContainer(
              duration: const Duration(milliseconds: 150),
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
              decoration: BoxDecoration(
                color: isActive ? Colors.white : Colors.transparent,
                borderRadius: BorderRadius.circular(6),
                boxShadow: isActive
                    ? [
                        BoxShadow(
                          color: Colors.black.withValues(alpha: 0.06),
                          blurRadius: 2,
                        ),
                      ]
                    : [],
              ),
              child: Text(
                '$m',
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: isActive ? FontWeight.bold : FontWeight.normal,
                  color: isActive ? Colors.blue.shade700 : Colors.grey.shade600,
                ),
              ),
            ),
          );
        }).toList(),
      ),
    );
  }
}
