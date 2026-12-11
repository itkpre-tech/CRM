<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Database\Query\Builder;

/** Shared safe filters for on-screen lists and CSV exports. */
class ResourceFilters
{
    public static function meta(array $spec): array
    {
        $selects = array_filter($spec['fields'], fn ($f) => $f['type']==='select');
        $state = null;
        foreach (['status','stage','availability','priority'] as $candidate) {
            foreach ($selects as $field) if ($field['name']===$candidate) { $state=$field; break 2; }
        }
        $columns = array_column($spec['fields'],'name');
        $date = null;
        foreach (['due_date','end_date','next_follow_up','scheduled_at','opened_at','sale_date','issued_on','start_date','created_at'] as $candidate) {
            if ($candidate==='created_at' || in_array($candidate,$columns,true)) { $date=$candidate; break; }
        }
        return ['state'=>$state,'date'=>$date];
    }

    public static function apply(Builder $query, Request $request, array $spec): array
    {
        $meta = self::meta($spec);
        $search = trim((string) $request->query('q',''));
        $search = mb_substr($search,0,100);
        if ($search!=='' && !empty($spec['search'])) {
            $escaped = addcslashes($search,'%_\\');
            $query->where(function ($builder) use ($spec,$escaped) {
                foreach ($spec['search'] as $field) $builder->orWhere($field,'like','%'.$escaped.'%');
            });
        }
        $state = (string) $request->query('state', $request->query('status',''));
        if ($meta['state'] && in_array($state,$meta['state']['options']??[],true)) {
            $query->where($meta['state']['name'],$state);
        } else $state='';
        $from = (string) $request->query('from','');
        $to = (string) $request->query('to','');
        $valid = function (string $date): bool {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)) return false;
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            return $parsed !== false && $parsed->format('Y-m-d') === $date;
        };
        if (!$valid($from)) $from='';
        if (!$valid($to)) $to='';
        if ($from && $meta['date']) $query->whereDate($meta['date'],'>=',$from);
        if ($to && $meta['date']) $query->whereDate($meta['date'],'<=',$to);
        if ($request->filled('link_field') && ctype_digit((string) $request->query('link_id'))) {
            foreach ($spec['fields'] as $field) {
                if ($field['name']===$request->query('link_field') && $field['type']==='relation') {
                    $query->where($field['name'],(int)$request->query('link_id'));
                    break;
                }
            }
        }
        $sort = (string) $request->query('sort','newest');
        $sorts = ['newest'=>['id','desc'],'oldest'=>['id','asc']];
        if ($meta['date']) {
            $sorts['date_asc'] = [$meta['date'],'asc'];
            $sorts['date_desc'] = [$meta['date'],'desc'];
        }
        if (!isset($sorts[$sort])) $sort='newest';
        [$col,$direction] = $sorts[$sort];
        $query->orderBy($col,$direction);
        if ($col!=='id') $query->orderByDesc('id');
        return compact('search','state','from','to','sort','meta');
    }
}
