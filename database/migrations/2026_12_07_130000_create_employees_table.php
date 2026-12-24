<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P12.7 — the people the company pays.
 *
 * The fields are the ones the phase asks for: the name, the job, the day
 * they started, the day they left if they have, the salary they are on
 * now, whether they sell, and the commission they sell for. The payroll
 * itself is P14 — what is built here is the row every later phase needs
 * to point at: the salary expense per employee (P14.1), the beneficiary
 * of an advance (P14.3), the commission on a salesperson's collected
 * income (P14.2), and the department a team's profit is read by (P14.4).
 *
 * Two columns carry a decision each.
 *
 * `user_id` is the only bridge between an employee and an account that
 * signs in, and it is deliberately nullable on both sides of the
 * sentence. P12.6 put `clients.sales_user_id` on *users* because §4 asks
 * "are these my clients?" about whoever is reading the screen (D-078), so
 * the commission report in P14.2 travels: client → sales_user_id → this
 * column → the employee and the department they were in that month.
 * Three states have to stay ordinary rather than exceptional: a
 * salesperson with an account and no employee row, an employee who never
 * signs in (most of them), and somebody who has left — whose account is
 * switched off from the users screen (P12.1) while their old clients stay
 * on it, so nobody's client list loses its owner.
 *
 * `commission_rate` is a plain column today and that is on purpose: every
 * rate in the system gets one reading by the date of the movement in
 * P12.8, along with §5's tax on revenue. A date of effect built only for
 * this column would be a second answer to a question that is about to get
 * its first.
 *
 * There is no `department_id` here. The department an employee belongs to
 * is a history and not a field — see the next migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();

            // The account this person signs in with, if they sign in at
            // all. Unique, so one account is never two employees — the
            // commission would be paid twice. Nulled rather than
            // restricted when an account is removed: the employee, their
            // salary and their history are still facts afterwards.
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();

            $table->string('name', 150);

            // What they do. Not required: the old years imported in P13
            // carry names and salaries, and not always a title.
            $table->string('job_title', 100)->nullable();

            $table->date('started_on');

            // The day they left. Null is somebody still here, and it is
            // what every "active employees" figure is read by — §10's
            // payroll share, P14.1's monthly sheet, P14.7's turnover.
            $table->date('ended_on')->nullable();

            // The salary they are on now, which is what P14.1 opens the
            // month's sheet with. Decimal like every other figure in the
            // system; no financial path in this project uses a float.
            $table->decimal('salary', 15, 2)->default(0);

            // Whether this person sells. The commission report reads it,
            // and so does §10's sales and marketing share — a salesperson
            // is not the same thing as an account with the sales role,
            // which is a permission.
            $table->boolean('is_sales')->default(false);

            // Their commission, as a percentage of the net income
            // collected from their clients (§2 principle 5 — on
            // collection, not on signature). Null is nobody's rate
            // rather than zero per cent, which reads the same on a
            // payslip and not in a report.
            $table->decimal('commission_rate', 5, 2)->nullable();

            $table->timestamps();

            // The two the screens and the reports read by: who is still
            // here, and who sells.
            $table->index('ended_on');
            $table->index('is_sales');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
