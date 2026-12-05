<?php
namespace GlpiPlugin\Advanceddashboard;

/** Only fixed same-origin GLPI paths; never accept a destination from a label. */
final class Drilldown
{
    public static function object(string $type,int $id): string
    {
        global $CFG_GLPI;
        if ($id<=0 || !in_array($type,['computer','printer','ticket'],true)) return '';
        return SafeDisplay::localUrl(($CFG_GLPI['root_doc']??'').'/front/'.$type.'.form.php?id='.$id);
    }
    public static function search(string $type,int $field,string $value,string $operator='equals'): string
    {
        global $CFG_GLPI;
        if (!in_array($type,['computer','printer','ticket'],true) || $field<=0) return '';
        return SafeDisplay::localUrl(($CFG_GLPI['root_doc']??'').'/front/'.$type.'.php?'.http_build_query([
            'reset'=>'reset','criteria'=>[['field'=>$field,'searchtype'=>$operator,'value'=>$value]]
        ],'','&',PHP_QUERY_RFC3986));
    }
    /** Old template rows contain names rather than IDs. Refuse to guess on duplicates. */
    public static function computersByName(array $names): array
    {
        Access::requireRead();
        global $DB;
        $names=array_values(array_unique(array_map('strval',$names)));
        if (!$names) return [];
        $ids=[];
        foreach(array_chunk($names,250) as $chunk){
            $rows=$DB->request(['SELECT'=>['id','name'],'FROM'=>'glpi_computers','WHERE'=>['name'=>$chunk,'is_deleted'=>0,'is_template'=>0]]);
            foreach($rows as $row) $ids[(string)$row['name']][]=(int)$row['id'];
        }
        $out=[];
        foreach($names as $name){
            $matches=$ids[$name]??[];
            $out[$name]=count($matches)===1?self::object('computer',$matches[0]):self::search('computer',1,$name);
        }
        return $out;
    }
}
