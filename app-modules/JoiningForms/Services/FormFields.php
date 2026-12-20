<?php

namespace AppModules\JoiningForms\Services;

use App\Enums\MaritalStatus;
use App\Enums\Salutation;
use App\Rules\NoEmoji;
use App\Services\Bank\IfscLookup;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * What a new employee fills in: everything on Add Employee except what HR decides (codes, official email, password,
 * designation, division, branch, pay, shift, reporting, role). The keys are the Add Employee field ids, so the approved
 * form is put straight into that page. Dates are kept as Y-m-d.
 */
class FormFields
{
    /** step => [title, [field => [label, type, required, options]]] */
    public static function steps(): array
    {
        $blood = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

        return [
            'personal' => ['Personal details', [
                'salutation' => ['Salutation', 'select', false, collect(Salutation::cases())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)])->all()],
                'first_name' => ['First name', 'text', true, ['max' => 50, 'auto' => 'given-name']],
                'middle_name' => ['Middle name', 'text', false, ['max' => 50, 'auto' => 'additional-name']],
                'last_name' => ['Last name', 'text', true, ['max' => 50, 'auto' => 'family-name']],
                'date_of_birth' => ['Date of birth', 'date', true, []],
                'gender' => ['Gender', 'select', true, ['male' => 'Male', 'female' => 'Female', 'others' => 'Others']],
                'blood_group' => ['Blood group', 'select', false, array_combine($blood, $blood)],
                'marital_status' => ['Marital status', 'select', true, collect(MaritalStatus::offered())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)])->all()],
                'marriage_anniversary_date' => ['Marriage date', 'date', false, []],
                'father_or_husband_name' => ['Father or husband name', 'text', true, ['max' => 100]],
                'qualification' => ['Highest qualification', 'text', true, ['max' => 150]],
                'pan_number' => ['PAN number', 'text', true, ['max' => 10, 'upper' => true, 'hint' => 'Like ABCDE1234F']],
                'aadhar_card_number' => ['Aadhaar number', 'text', true, ['max' => 12, 'digits' => true, 'hint' => '12 digits']],
                'about_me' => ['About you', 'textarea', false, ['max' => 1000]],
            ]],
            'contact' => ['Contact and address', [
                'personal_email' => ['Personal email', 'email', true, ['max' => 100, 'auto' => 'email']],
                'country' => ['Country', 'country', true, []],
                'country_phonecode' => ['Country code', 'phonecode', true, []],
                'mobile' => ['Mobile number', 'tel', true, ['max' => 15, 'digits' => true, 'auto' => 'tel-national']],
                'address' => ['Communication address', 'textarea', true, ['max' => 500]],
                'permanent_address' => ['Permanent address', 'textarea', true, ['max' => 500]],
            ]],
            'bank' => ['Bank details', [
                'personal_account_number' => ['Bank account number', 'text', true, ['max' => 18, 'digits' => true]],
                'personal_account_number_confirmation' => ['Type the account number again', 'text', true, ['max' => 18, 'digits' => true]],
                'ifsc_code' => ['IFSC code', 'text', true, ['max' => 11, 'upper' => true, 'hint' => 'On your cheque book or passbook']],
                'pf_account_number' => ['PF account number or UAN', 'text', false, ['max' => 30, 'hint' => 'If you have one from an earlier job']],
                'esi_number' => ['ESI number', 'text', false, ['max' => 20, 'digits' => true, 'hint' => 'If you have one from an earlier job']],
            ]],
            'work' => ['Experience and passport', [
                'passport_number' => ['Passport number', 'text', false, ['max' => 8, 'upper' => true, 'hint' => 'Like A1234567']],
                'passport_date_of_issue' => ['Date of issue', 'date', false, []],
                'passport_place_of_issue' => ['Place of issue', 'text', false, ['max' => 100]],
                'passport_valid_up_to' => ['Valid until', 'date', false, []],
            ]],
            'documents' => ['Documents', []],
            'declare' => ['Check and send', [
                'candidate_signature' => ['Your full name, as your signature', 'text', true, ['max' => 100]],
            ]],
        ];
    }

    /** Rows that can repeat: field => [label, type, required within a row, highest length] */
    public const CONTACT = ['name' => ['Name', 'text', true, 100], 'relation' => ['Relation', 'select', true, 20], 'number' => ['Mobile number', 'tel', true, 20]];

    public const EXPERIENCE = ['company' => ['Company', 'text', true, 100], 'location' => ['Location', 'text', false, 150], 'designation' => ['Designation', 'text', true, 100],
        'joining' => ['From', 'date', true, 10], 'leaving' => ['To (leave empty if you still work there)', 'date', false, 10]];

    public const RELATIONS = ['Spouse', 'Father', 'Mother', 'Brother', 'Sister', 'Friend', 'Colleague', 'Other'];

    public const MAX_ROWS = 10;

    /** kind => [label, required, Add Employee checklist item (null: kept with its own document type), hint] */
    public const DOCUMENTS = [
        'photo' => ['Passport size photo', true, null, 'JPG or PNG'],
        'pan_card' => ['PAN card', true, null, ''],
        'aadhaar_card' => ['Aadhaar card', true, null, 'Front and back'],
        'bank_proof' => ['Bank proof', true, 'bank_statement', 'Cancelled cheque, passbook or statement'],
        'education' => ['Education certificates', true, 'educational_testimonials', '10th, 12th, degree and others'],
        'resume' => ['Resume', false, 'resume_copy', ''],
        'experience_letter' => ['Experience letters', false, 'experience_letter', 'If you have worked before'],
        'relieving_letter' => ['Relieving letters', false, 'relieving_letter', 'If you have worked before'],
        'payslips' => ['Last 3 payslips or salary certificate', false, 'salary_certificate', 'If you have worked before'],
        'form_16' => ['Form 16', false, 'form_16', 'If you have worked before'],
        'references' => ['Two references', false, 'two_references', ''],
        'passport' => ['Passport', false, 'passport_copy', 'If you have one'],
    ];

    /** kind => employee document type, for those without a checklist item */
    public const DOC_TYPES = ['pan_card' => 'pan', 'aadhaar_card' => 'aadhaar'];

    /** @return array<string, array> every single field, by key */
    public static function all(): array
    {
        return array_merge(...array_values(array_map(fn ($s) => $s[1], self::steps())));
    }

    /** Only our own fields, as plain trimmed text of a sensible length: what a draft keeps. */
    public static function clean(array $in): array
    {
        $text = fn ($v) => is_scalar($v) ? trim(str_replace("\0", '', (string) $v)) : '';
        $out = [];

        foreach (self::all() as $key => [, , , $opt]) {
            $v = $text($in[$key] ?? '');
            $v = !empty($opt['upper']) ? strtoupper((string) preg_replace('/\s+/', '', $v)) : $v;
            $v = !empty($opt['digits']) ? (string) preg_replace('/[^0-9]/', '', $v) : $v;
            $out[$key] = mb_substr($v, 0, $opt['max'] ?? 100);
        }

        foreach (['contacts' => self::CONTACT, 'experience' => self::EXPERIENCE] as $list => $columns) {
            $out[$list] = [];

            foreach (array_slice(array_values(is_array($in[$list] ?? null) ? $in[$list] : []), 0, self::MAX_ROWS) as $row) {
                $clean = [];

                foreach ($columns as $key => [, , , $max]) {
                    $clean[$key] = mb_substr($text(is_array($row) ? ($row[$key] ?? '') : ''), 0, $max);
                }

                if (implode('', $clean) !== '') {
                    $out[$list][] = $clean;
                }
            }
        }

        return $out;
    }

    /**
     * What is missing or wrong, by the rules of Add Employee.
     *
     * @param  array<string, mixed> $data  clean()
     * @param  array<int, string>   $kinds the documents that are there
     * @return array<string, string> field => message
     */
    public static function problems(array $data, array $kinds, bool $consent, string $today): array
    {
        $name = fn (int $max) => ['max:' . $max, 'regex:' . NoEmoji::TEXT_ONLY];
        $rules = [
            'first_name' => $name(50), 'middle_name' => $name(50), 'last_name' => $name(50), 'father_or_husband_name' => $name(100),
            'date_of_birth' => ['date_format:Y-m-d', 'before:' . Carbon::parse($today)->subYears(14)->toDateString(), 'after:1930-01-01'],
            'marriage_anniversary_date' => ['date_format:Y-m-d', 'before_or_equal:' . $today],
            'pan_number' => ['regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'aadhar_card_number' => ['digits:12'],
            'personal_email' => ['email:rfc,strict'],
            'country' => ['integer'],
            'country_phonecode' => ['integer'],
            'mobile' => [($data['country_phonecode'] ?? '') === '91' ? 'regex:/^[6-9][0-9]{9}$/' : 'digits_between:6,15'],
            'personal_account_number' => [function ($attribute, $value, $fail) {
                if ($problem = IfscLookup::accountNumberProblem($value)) {
                    $fail($problem);
                }
            }],
            'personal_account_number_confirmation' => ['same:personal_account_number'],
            'ifsc_code' => ['regex:' . IfscLookup::PATTERN],
            'pf_account_number' => ['regex:/^[A-Za-z0-9\/\-]+$/'],
            'esi_number' => ['digits_between:5,20'],
            'passport_number' => ['regex:/^[A-Z][0-9]{7}$/'],
            'passport_date_of_issue' => ['date_format:Y-m-d', 'before_or_equal:' . $today],
            'passport_place_of_issue' => ['regex:/^[A-Za-z,.\- ]+$/'],
            'passport_valid_up_to' => array_merge(['date_format:Y-m-d'], empty($data['passport_date_of_issue']) ? [] : ['after:passport_date_of_issue']),
            'candidate_signature' => ['regex:/^[A-Za-z ]+$/'],
        ];

        foreach (self::all() as $key => [, $type, $required, $opt]) {
            $need = $required || ($key === 'marriage_anniversary_date' && ($data['marital_status'] ?? '') === MaritalStatus::Married->value);
            $rules[$key] = array_merge([$need ? 'required' : 'nullable'], $rules[$key] ?? [], $type === 'select' ? ['in:' . implode(',', array_keys($opt))] : []);
        }

        $rules['contacts'] = 'required|array|min:1';

        foreach ($data['contacts'] ?? [] as $i => $row) {
            $rules["contacts.$i.name"] = array_merge(['required'], $name(100));
            $rules["contacts.$i.relation"] = 'required|in:' . implode(',', self::RELATIONS);
            $rules["contacts.$i.number"] = ['required', 'regex:' . NoEmoji::INDIAN_MOBILE];
        }

        foreach ($data['experience'] ?? [] as $i => $row) {
            $rules["experience.$i.company"] = 'required';
            $rules["experience.$i.designation"] = 'required';
            $rules["experience.$i.joining"] = 'required|date_format:Y-m-d|before_or_equal:' . $today;
            $rules["experience.$i.leaving"] = 'nullable|date_format:Y-m-d|before_or_equal:' . $today . '|after_or_equal:experience.' . $i . '.joining';
        }

        $errors = array_map(fn ($e) => $e[0], Validator::make($data, $rules, [
            'required' => 'Please fill this in.',
            'contacts.required' => 'Add at least one person we can call in an emergency.',
            'regex' => 'Please check this.',
            'in' => 'Please choose from the list.',
            'integer' => 'Please choose from the list.',
            'email' => 'Please check this email address.',
            'date_format' => 'Please enter a valid date.',
            'digits' => 'This must be :digits digits.',
            'digits_between' => 'Please check this number.',
            'same' => 'This does not match the account number.',
            'before_or_equal' => 'This date cannot be in the future.',
            'after_or_equal' => 'This is before the start date.',
            'after' => 'Please check this date.',
            'date_of_birth.before' => 'Please check your date of birth.',
            'date_of_birth.after' => 'Please check your date of birth.',
            'pan_number.regex' => 'A PAN looks like ABCDE1234F.',
            'mobile.regex' => 'Enter a 10-digit mobile number.',
            'contacts.*.number.regex' => 'Enter a 10-digit Indian mobile number.',
            'ifsc_code.regex' => 'An IFSC has 11 characters, like SBIN0001234.',
            'passport_number.regex' => 'A passport number looks like A1234567.',
            'candidate_signature.regex' => 'Letters and spaces only, please.',
        ])->errors()->toArray());

        if (!isset($errors['ifsc_code'])) {
            $bank = app(IfscLookup::class)->lookup($data['ifsc_code']);

            // The directory being out of reach does not stop anyone; a code it does not know does
            if ($bank['status'] === 'invalid') {
                $errors['ifsc_code'] = $bank['message'];
            }
        }

        foreach (self::DOCUMENTS as $kind => [, $required]) {
            if ($required && !in_array($kind, $kinds, true)) {
                $errors['file_' . $kind] = 'Please attach this.';
            }
        }

        if (!$consent) {
            $errors['consent'] = 'Please tick the box.';
        }

        return $errors;
    }

    /** A value as people read it. */
    public static function shown(string $key, $value, string $format): string
    {
        [, $type, , $opt] = self::all()[$key] ?? ['', 'text', false, []];

        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'date' => self::date($value, $format),
            'select' => (string) ($opt[$value] ?? $value),
            'country' => (string) (countries()->firstWhere('id', (int) $value)?->nicename ?? $value),
            'phonecode' => '+' . $value,
            default => (string) $value,
        };
    }

    public static function date(?string $value, string $format): string
    {
        return $value && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? Carbon::parse($value)->format($format) : '';
    }
}
