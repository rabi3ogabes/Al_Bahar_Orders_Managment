<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Services\CompanyDocumentStore;
use App\Domain\Companies\Services\CompanyStatement;
use App\Domain\Identity\Services\AccessControl;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The private files of company accounts in the dashboard (docs/api/COMPANY_ACCOUNTS.md): the commercial registration a company sent with its
 * application (a short-lived signed link, re-checked against companies.view) and a company's monthly statement as a PDF.
 */
class CompanyFileController extends Controller
{
    public function document(Request $request, CompanyApplication $application, AccessControl $access, CompanyDocumentStore $store): Response
    {
        abort_unless($access->allowsGlobally($request->user(), 'companies.view'), 403);
        abort_unless($application->hasDocument(), 404);

        return $store->response($application);
    }

    public function statement(Request $request, Company $company, AccessControl $access, CompanyStatement $statements): Response
    {
        abort_unless($access->allowsGlobally($request->user(), 'companies.view'), 403);
        $month = CompanyStatement::month(is_string($request->query('month')) ? $request->query('month') : null);
        $locale = in_array($request->query('lang'), ['en', 'ar'], true) ? (string) $request->query('lang') : app()->getLocale();

        return $statements->pdf($company, $month, $locale)->download(CompanyStatement::filename($company, $month->format('Y-m')));
    }
}
