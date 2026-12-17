<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts and contacts (ARO-CRM-SRS-001 4.2, 4.3): the fields that were missing, and Sales -> Contacts in the sidebar for
 * everyone who has Accounts. Existing contact names are split into first and last name. Safe to run more than once.
 */
return new class extends Migration {

    public function up(): void
    {
        $add = function (string $table, array $columns) {
            $new = array_filter($columns, fn ($name) => !Schema::hasColumn($table, $name), ARRAY_FILTER_USE_KEY);
            if ($new) {
                Schema::table($table, function (Blueprint $t) use ($new) {
                    foreach ($new as $name => $make) {
                        $make($t, $name);
                    }
                });
            }

            return $new;
        };
        $text = fn (int $n) => fn (Blueprint $t, $name) => $t->string($name, $n)->nullable();
        $user = fn (Blueprint $t, $name) => $t->unsignedInteger($name)->nullable()->index();

        $add('client_details', [
            'next_review_date' => fn (Blueprint $t, $n) => $t->date($n)->nullable()->index(),
            'relationship_owner_id' => $user,
            'pan_number' => $text(10), 'overseas_tax_no' => $text(40),          // PAN; VAT / GST number abroad
            'services_interest' => $text(191),                                   // service lines, comma separated
        ]);

        $new = $add('client_contacts', [
            'salutation' => $text(20), 'first_name' => $text(100), 'last_name' => $text(100), 'department' => $text(120), 'email2' => $text(191),
            'mobile' => $text(40), 'other_phone' => $text(40), 'assistant_name' => $text(120), 'assistant_phone' => $text(40),
            'other_address' => $text(500), 'lead_source' => $text(60), 'description' => fn (Blueprint $t, $n) => $t->text($n)->nullable(),
            'vendor_firm_id' => $user,                                           // the consultant firm the person is from (an account)
            'owner_id' => $user,
            'email_opt_out' => fn (Blueprint $t, $n) => $t->boolean($n)->default(false),
            'left_on' => fn (Blueprint $t, $n) => $t->date($n)->nullable(),
        ]);

        if (isset($new['last_name'])) {
            foreach (DB::table('client_contacts')->whereNull('last_name')->whereNotNull('contact_name')->get(['id', 'contact_name']) as $c) {
                $words = preg_split('/\s+/', trim((string) $c->contact_name)) ?: [];
                $title = strtolower(rtrim($words[0] ?? '', '.'));
                $salutation = count($words) > 1 && in_array($title, ['mr', 'ms', 'mrs', 'dr', 'prof', 'er'], true) ? $title : null;
                $words = $salutation ? array_slice($words, 1) : $words;
                $last = (string) array_pop($words);
                DB::table('client_contacts')->where('id', $c->id)->update(['salutation' => $salutation, 'last_name' => mb_substr($last, 0, 100), 'first_name' => mb_substr(implode(' ', $words), 0, 100) ?: null]);
            }
            // the contact's owner starts as the account's owner
            DB::table('client_contacts as c')->join('client_details as d', 'd.user_id', '=', 'c.user_id')->whereNull('c.owner_id')->whereNotNull('d.account_owner_id')
                ->update(['c.owner_id' => DB::raw('d.account_owner_id')]);
        }

        $this->sidebar();
    }

    private function sidebar(): void
    {
        $accounts = DB::table('sidebar_menus')->where('slug', 'crm-accounts-index')->first();
        if (!$accounts || DB::table('sidebar_menus')->where('slug', 'crm-contacts')->exists()) {
            return;
        }

        $menuId = DB::table('sidebar_menus')->insertGetId(['company_id' => $accounts->company_id, 'parent_id' => $accounts->parent_id, 'name' => 'Contacts', 'slug' => 'crm-contacts', 'route' => 'crm.people.index',
            'permission_key' => $accounts->permission_key, 'permission_rule' => $accounts->permission_rule, 'level' => $accounts->level, 'sort_order' => 11, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (DB::table('role_menus')->where('menu_id', $accounts->id)->pluck('role_id') as $roleId) {
            DB::table('role_menus')->insertOrIgnore(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }

        if (method_exists(\App\Models\User::class, 'forgetAllMenuCaches')) {
            \App\Models\User::forgetAllMenuCaches();
        }
    }

    public function down(): void
    {
        $ids = DB::table('sidebar_menus')->where('slug', 'crm-contacts')->pluck('id');
        DB::table('role_menus')->whereIn('menu_id', $ids)->delete();
        DB::table('sidebar_menus')->whereIn('id', $ids)->delete();
    }
};
