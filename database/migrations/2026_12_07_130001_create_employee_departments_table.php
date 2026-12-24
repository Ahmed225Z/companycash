<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.7 — which team somebody was on, and from when.
 *
 * This table is the acceptance criterion of the phase: "an employee moved
 * department in a given month, so the reports of the months before it
 * stay on their old department". A `department_id` column on the employee
 * could not keep that promise — it holds one answer, the current one, and
 * the day somebody moves, last March's payroll silently moves with them.
 * So the department is a history: a row per move, carrying the day it
 * took effect, and "the department of this employee on that date" is the
 * last row on or before it (see Employee::departmentOn).
 *
 * Three rules are in the shape of the table rather than in the screens:
 *
 * Everybody has a row from their first day. CreateEmployee writes the
 * first assignment at `started_on`, which is what makes "every employee
 * has a department" a promise the reports can rely on instead of a field
 * somebody has to remember — the same reading as the shared department
 * for an expense (P12.3).
 *
 * One move per day: the pair is unique. Recording a second move for a
 * day somebody has already been moved on is a *correction* of that move,
 * not another move — a person is not on two teams on one morning.
 *
 * And the rows go with the employee (cascade) but never with the
 * department (restricted), because a department with history behind it is
 * not something to delete. Nothing in the system deletes one anyway: the
 * nine arrive with the schema (P12.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_departments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();

            // The day this department became theirs. A date and not a
            // month: §15's scenarios move people mid-month, and a month
            // is read off a date rather than the other way round.
            $table->date('from_date');

            $table->timestamps();

            // One row per employee per day — the correction rule above.
            $table->unique(['employee_id', 'from_date']);

            // Who was on this team then: P14.4 reads a department's
            // payroll, which is this index read the other way.
            $table->index(['department_id', 'from_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_departments');
    }
};
