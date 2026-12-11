<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM phase 3 add-ons (Tenders, 10 Dec 2026 review):
 *   crm_tenders               + bid / no-bid scorecard, technical and financial opening dates, bid validity, missing-documents note
 *   crm_company_documents     the company document library (GST, PAN, MSME, ISO, turnover ...) with expiry; files kept private
 *   crm_tender_documents      library documents attached to a tender
 *   crm_tender_securities     EMD / bid security / performance guarantee: how paid, validity, refund due, refunded
 *   crm_tender_corrigenda     amendments (a new deadline moves the tender's deadline)
 *   crm_tender_queries        pre-bid queries and their answers
 *   crm_tender_tasks          bid team tasks (a document to prepare, by whom, by when)
 *   crm_tender_bidders        the result: every bidder, quoted amount, status, rank (L1 analysis)
 *   crm_tender_portals        tender portals watched, with when they were last checked
 * Safe to run more than once.
 */
return new class extends Migration {

    public function up(): void
    {
        $columns = [
            'scorecard' => fn (Blueprint $t) => $t->text('scorecard')->nullable(),
            'scorecard_score' => fn (Blueprint $t) => $t->unsignedTinyInteger('scorecard_score')->nullable(),
            'scorecard_by' => fn (Blueprint $t) => $t->unsignedInteger('scorecard_by')->nullable(),
            'scorecard_at' => fn (Blueprint $t) => $t->dateTime('scorecard_at')->nullable(),
            'tech_opening_at' => fn (Blueprint $t) => $t->dateTime('tech_opening_at')->nullable(),
            'fin_opening_at' => fn (Blueprint $t) => $t->dateTime('fin_opening_at')->nullable(),
            'bid_validity_until' => fn (Blueprint $t) => $t->date('bid_validity_until')->nullable(),
            'missing_docs_note' => fn (Blueprint $t) => $t->string('missing_docs_note', 500)->nullable(),
        ];

        if (Schema::hasTable('crm_tenders')) {
            foreach ($columns as $column => $add) {
                if (!Schema::hasColumn('crm_tenders', $column)) {
                    Schema::table('crm_tenders', $add);
                }
            }
        }

        $this->create('crm_company_documents', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('company_id')->index();
            $t->string('name', 191);
            $t->string('category', 60)->nullable();      // a tender_document value: the checklist item it satisfies
            $t->string('doc_number', 120)->nullable();
            $t->date('issued_on')->nullable();
            $t->date('expires_on')->nullable()->index();
            $t->string('file_name', 191)->nullable();
            $t->string('file_path', 255)->nullable();    // under storage/app (private)
            $t->unsignedInteger('file_size')->default(0);
            $t->string('notes', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('uploaded_by')->nullable();
            $t->timestamps();
        });

        $this->create('crm_tender_documents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id')->index();
            $t->unsignedBigInteger('document_id');
            $t->unsignedInteger('attached_by')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['tender_id', 'document_id']);
        });

        $this->create('crm_tender_securities', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id')->index();
            $t->string('kind', 20);                      // emd / bid_security / pbg
            $t->string('mode', 20)->nullable();          // online / dd / bg / fdr / exempt
            $t->decimal('amount', 15, 2)->nullable();
            $t->string('reference', 120)->nullable();
            $t->string('bank', 120)->nullable();
            $t->date('paid_on')->nullable();
            $t->date('valid_until')->nullable();
            $t->date('refund_due')->nullable()->index();
            $t->string('status', 20)->default('held');   // held / refund_requested / refunded / forfeited / adjusted
            $t->date('refunded_on')->nullable();
            $t->string('notes', 500)->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
        });

        $this->create('crm_tender_corrigenda', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id')->index();
            $t->string('number', 60)->nullable();
            $t->date('issued_on');
            $t->text('summary');
            $t->dateTime('old_deadline_at')->nullable();
            $t->dateTime('new_deadline_at')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        $this->create('crm_tender_queries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id')->index();
            $t->text('question');
            $t->date('asked_on');
            $t->text('answer')->nullable();
            $t->date('answered_on')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
        });

        $this->create('crm_tender_tasks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id')->index();
            $t->string('title', 191);
            $t->string('document', 60)->nullable();      // a tender_document value: done ticks it on the checklist
            $t->unsignedInteger('assignee_id')->nullable()->index();
            $t->date('due_date')->nullable();
            $t->string('status', 10)->default('open');   // open / done
            $t->dateTime('done_at')->nullable();
            $t->unsignedInteger('done_by')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
        });

        $this->create('crm_tender_bidders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tender_id')->index();
            $t->string('bidder', 191);
            $t->boolean('is_us')->default(false);
            $t->decimal('quoted_amount', 15, 2)->nullable();
            $t->string('technical', 20)->nullable();     // qualified / disqualified
            $t->unsignedSmallInteger('rank')->nullable();
            $t->string('remarks', 255)->nullable();
            $t->timestamps();
        });

        $this->create('crm_tender_portals', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('company_id')->index();
            $t->string('name', 150);
            $t->string('url', 500);
            $t->string('notes', 255)->nullable();
            $t->string('service_line', 20)->nullable();
            $t->dateTime('last_checked_at')->nullable();
            $t->unsignedInteger('last_checked_by')->nullable();
            $t->timestamps();
        });

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (['tender.doc_expiry_days' => '30', 'tender.validity_alert_days' => '15', 'tender.require_checklist' => '1'] as $key => $value) {
                DB::table('crm_settings')->insertOrIgnore(['company_id' => $companyId, 'key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            }

            // the pre-bid meeting placed from a tender is a meeting with this purpose
            DB::table('crm_options')->insertOrIgnore(['company_id' => $companyId, 'list' => 'meeting_purpose', 'value' => 'prebid', 'label' => 'Pre-bid meeting',
                'sort_order' => 90, 'is_active' => 1, 'is_system' => 1, 'created_at' => now(), 'updated_at' => now()]);

            if (!DB::table('crm_tender_portals')->where('company_id', $companyId)->exists()) {
                foreach ([['CPPP (Central Public Procurement Portal)', 'https://eprocure.gov.in/eprocure/app'], ['GeM (Government e-Marketplace)', 'https://gem.gov.in'],
                    ['AP eProcurement', 'https://tender.apeprocurement.gov.in'], ['Telangana eProcurement', 'https://tender.telangana.gov.in']] as [$name, $url]) {
                    DB::table('crm_tender_portals')->insert(['company_id' => $companyId, 'name' => $name, 'url' => $url, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    private function create(string $table, callable $schema): void
    {
        if (!Schema::hasTable($table)) {
            Schema::create($table, $schema);
        }
    }

    public function down(): void
    {
        foreach (['crm_tender_portals', 'crm_tender_bidders', 'crm_tender_tasks', 'crm_tender_queries', 'crm_tender_corrigenda', 'crm_tender_securities',
            'crm_tender_documents', 'crm_company_documents'] as $table) {
            Schema::dropIfExists($table);
        }

        foreach (['scorecard', 'scorecard_score', 'scorecard_by', 'scorecard_at', 'tech_opening_at', 'fin_opening_at', 'bid_validity_until', 'missing_docs_note'] as $column) {
            if (Schema::hasColumn('crm_tenders', $column)) {
                Schema::table('crm_tenders', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
