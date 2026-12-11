<?php
/** Standalone offline Admin regression suite. */
declare(strict_types=1);
require __DIR__.'/regression-bootstrap.php';

use App\Http\Controllers\RemsAdminController;
use App\Support\RemsAdmin;

$developer = (object) ['id'=>1, 'name'=>'Fixture developer', 'active'=>1];
$file = (object) ['id'=>1, 'title'=>'Fixture document', 'original_name'=>'fixture.pdf', 'created_at'=>'2026-01-01'];
$records = [
    'aliases' => (object) ['id'=>1, 'target'=>'admin:master', 'alias'=>'Fixture alias', 'description'=>'Description', 'active'=>1],
    'master' => (object) ['id'=>1, 'category'=>'Countries', 'name'=>'Fixture country', 'active'=>1],
    'developers' => (object) ['id'=>1, 'name'=>'Fixture developer', 'country'=>'UAE', 'description'=>null, 'website'=>null, 'active'=>1],
    'projects' => (object) ['id'=>1, 'name'=>'Fixture project', 'developer_id'=>1, 'availability'=>'Available', 'availability_date'=>'2026-01-01', 'country'=>'UAE', 'state'=>'Dubai', 'city'=>'Dubai', 'location'=>'Fixture location', 'verified'=>0, 'financed'=>0, 'active'=>1, 'description'=>null],
    'errors' => (object) ['id'=>1, 'created_at'=>'2026-01-01', 'actor'=>'Fixture actor', 'exception'=>'RuntimeException', 'message'=>'Fixture error', 'database_error'=>0, 'page'=>'fixture', 'ip'=>'127.0.0.1', 'resolved_at'=>null],
    'rss-properties' => (object) ['id'=>1, 'reference'=>'TEST-1', 'title'=>'Fixture property', 'property_type'=>'Apartment', 'status'=>'available', 'created_at'=>'2026-01-01', 'published_at'=>null],
];
$controller = new RemsAdminController();
foreach (RemsAdmin::PAGES as $page => $title) {
    $request = $requestFor('/admin-tools/rems/'.$page);
    $connection->pretend(function () use ($controller, $request, $page, $title, $records, $file, $developer, $paginator, $checkHtml): void {
        $view = $controller->index($request, $page);
        $checkHtml($view->render(), $title);
        $data = $view->getData();
        if (isset($data['fields'])) {
            $record = $records[$page];
            $data['rows'] = $paginator([$record]);
            $data['edit'] = $record;
            $data['developers'] = collect([$developer]);
            if ($page === 'projects') {
                $data['images'] = collect([$file]);
            }
            $html = view('crm.rems-admin.index', $data)->render();
            $checkHtml($html, 'Edit record');
            $checkHtml($html, 'Delete');
            if ($page === 'projects') {
                $checkHtml($html, 'fixture.pdf');
                requireCondition(str_contains($html, 'name="developer_id"'), 'Project developer field missing');
            }
        } elseif (in_array($page, ['policies', 'manual'], true)) {
            $data['files'] = $paginator([$file]);
            $checkHtml(view('crm.rems-admin.index', $data)->render(), 'fixture.pdf');
        } elseif (isset($records[$page])) {
            $data['rows'] = $paginator([$records[$page]]);
            $checkHtml(view('crm.rems-admin.index', $data)->render(), $page === 'errors' ? 'Fixture error' : 'Fixture property');
        } elseif ($page === 'rss-settings') {
            $data['settings'] = (object) ['title'=>'Fixture RSS', 'link'=>'https://example.invalid', 'description'=>'Fixture description', 'active'=>1, 'link_template'=>'https://example.invalid/<%ID%>'];
            $checkHtml(view('crm.rems-admin.index', $data)->render(), 'Fixture RSS');
        }
    });
    echo "PASS: Admin {$page} (controller, layout and relevant fixtures)\n";
}
foreach (RemsAdmin::REPORTS as $key => $spec) {
    $request = $requestFor('/admin-tools/rems/reports?report='.$key.'&from=2026-01-01&to=2026-12-31');
    $connection->pretend(function () use ($controller, $request, $spec, $paginator, $checkHtml): void {
        $view = $controller->index($request, 'reports');
        $checkHtml($view->render(), $spec[0]);
        $data = $view->getData();
        $data['rows'] = $paginator([(object) array_fill_keys($spec[3], 'Report fixture')]);
        $checkHtml(view('crm.rems-admin.index', $data)->render(), 'Report fixture');
    });
    echo "PASS: report {$key} (empty and populated)\n";
}
echo "Offline checks passed. No live MySQL operations were performed.\n";
