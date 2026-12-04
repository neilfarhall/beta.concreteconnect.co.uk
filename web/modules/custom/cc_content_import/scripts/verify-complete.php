<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$importer=\Drupal::service('cc_content_import.complete');
$out=['missing'=>[],'counts'=>[],'references'=>[],'authors'=>[],'preserved_layout_warnings'=>[]];
foreach (['taxonomy_term','block_content','media','paragraph','node','path_alias'] as $type) {
  $def=$importer->definition($type);
  $query=$importer->source()->select($def->getDataTable()?:$def->getBaseTable(),'e')->fields('e',[$def->getKey('id')]);
  if ($def->getKey('bundle')) {$query->addField('e',$def->getKey('bundle'),'bundle');}
  if ($def->getDataTable()) {$query->condition('default_langcode',1);}
  if ($type==='path_alias') {
    $query->leftJoin('node','n',"n.nid=CAST(SUBSTRING(e.path,7) AS UNSIGNED) AND e.path = CONCAT('/node/', n.nid)");
    $query->leftJoin('taxonomy_term_data','t',"t.tid=CAST(SUBSTRING(e.path,16) AS UNSIGNED) AND e.path = CONCAT('/taxonomy/term/', t.tid)");
    $query->where('(n.nid IS NOT NULL OR t.tid IS NOT NULL)');
  }
  $processed=0;
  foreach ($query->execute() as $row) {
    $id=(int)$row->{$def->getKey('id')};
    $map=$importer->map()->get("$type:$id");
    $entity=$map?\Drupal::entityTypeManager()->getStorage($type)->load($map['id']):NULL;
    if (!$entity || $entity->uuid()!==$map['uuid']) {$out['missing'][]="$type:$id";continue;}
    $bundle=$row->bundle??$type;
    $out['counts'][$type][$bundle]=($out['counts'][$type][$bundle]??0)+1;
    if (++$processed % 100 === 0) { $importer->release(); }
    if (in_array($type,['node','paragraph','media'])) {
      foreach ($entity->getFieldDefinitions() as $name=>$field) {
        if (!$field->getSetting('target_type') || in_array($name,['uid','revision_uid'],TRUE)) {continue;}
        foreach ($entity->get($name) as $item) {
          if (!$item->target_id) {continue;}
          if (!$item->entity) {
            $key=$name==='layout_selection'?'preserved_layout_warnings':'references';
            $out[$key][]="$type:$id:$name:".$item->target_id;
          }
          if (isset($item->target_revision_id) && $item->entity && (int)$item->entity->getRevisionId()!==(int)$item->target_revision_id) {$out['references'][]="revision:$type:$id:$name";}
        }
      }
    }
  }
  \Drupal::entityTypeManager()->getStorage($type)->resetCache();
}
foreach ($importer->map()->getAll() as $key=>$value) {
  if (str_starts_with($key,'user:')) {
    $u=\Drupal\user\Entity\User::load($value['id']);
    $out['authors'][$key]=['id'=>(int)$u->id(),'blocked'=>$u->isBlocked(),'roles'=>$u->getRoles(TRUE),'mail_empty'=>!$u->getEmail()];
  }
}
$out['deleted_source_references']=\Drupal::keyValue('cc_content_import.source_gaps')->getAll();
print json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
if ($out['missing']||$out['references']) {throw new \RuntimeException('Complete migration verification found unresolved content or references.');}
