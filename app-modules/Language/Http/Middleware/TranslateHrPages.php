<?php

namespace AppModules\Language\Http\Middleware;

use AppModules\Language\Support\PageTranslator;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telugu / Hindi on the HR pages (2026-12-17): the HR views are locked, so the English left on them is translated as
 * the page goes out (PageTranslator). Only for a signed-in user in te / hi, only these HR addresses, never a printout
 * (payslip, letter, Form 16, statement, preview, PDF): those stay English. English pages are not touched.
 */
class TranslateHrPages
{
    public const AREAS = ['employees', 'employee-import', 'attendances', 'attendance-import', 'attendance-rules', 'biometric', 'holidays', 'leaves', 'leave-management',
        'leave-year-end', 'leaves-quota', 'pay-elements', 'payroll-dashboard', 'payroll-import', 'payroll-run', 'payroll-register', 'payroll-attendance', 'my-payslips', 'payslips',
        'salary-revisions', 'settlements', 'income-tax', 'resignation', 'resignation-management', 'resignations', 'letters', 'designations', 'departments', 'ot-hours',
        'shift-rosters', 'shift-change', 'employee-shifts', 'probation-requests', 'statutory-returns', 'offer-letters', 'relieving-letters', 'my-team', 'appreciations', 'awards',
        'settings/attendance-settings', 'settings/biometric-settings', 'settings/leaves-settings', 'settings/notice-period-settings', 'settings/offer-letter-settings',
        'settings/payslip-settings', 'settings/employee-shifts', 'employee-exit', 'employee-termination', 'leave-year-end'];

    private const PRINTOUTS = '#(print|preview|pdf|download|form-16|statement|hike-|letter/view|/sheet|/document)#i';

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (!in_array(app()->getLocale(), ['te', 'hi'], true) || !auth()->check() || !self::isHr($request->path()) || preg_match(self::PRINTOUTS, $request->path())) {
            return $response;
        }

        try {
            if ($response instanceof JsonResponse) {
                $data = $response->getData();
                $t = new PageTranslator();
                foreach (['html', 'view', 'data'] as $k) {
                    if (is_object($data) && isset($data->{$k}) && is_string($data->{$k}) && str_contains($data->{$k}, '<')) {
                        $data->{$k} = $t->html($data->{$k});
                    }
                }
                $response->setData($data);
            } elseif (str_contains((string) $response->headers->get('Content-Type'), 'text/html') && method_exists($response, 'getContent') && is_string($response->getContent())) {
                $response->setContent((new PageTranslator())->html($response->getContent()));
            }
        } catch (\Throwable $e) {
            report($e);   // the page still goes out, in English
        }

        return $response;
    }

    public static function isHr(string $path): bool
    {
        $path = preg_replace('#^(account/)#', '', trim($path, '/'));
        foreach (self::AREAS as $a) {
            if ($path === $a || str_starts_with($path, $a . '/')) {
                return true;
            }
        }

        return false;
    }
}
