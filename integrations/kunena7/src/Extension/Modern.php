<?php
namespace Uddeim\Plugin\System\Modern\Extension;
defined('_JEXEC') or die;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;
final class Modern extends CMSPlugin implements SubscriberInterface {
 public static function getSubscribedEvents(): array {return ['onBeforeCompileHead'=>'prepare','onAfterRender'=>'insertPanel'];}
 private string $panel = '';
 private string $menu = '';
 private string $mode = 'menu';
 public function prepare(): void {
  $app=$this->getApplication();
  if (!$app->isClient('site') || $app->getInput()->getCmd('option')!=='com_kunena' || $app->getDocument()->getType()!=='html' || !ComponentHelper::isEnabled('com_uddeim') || PluginHelper::isEnabled('system','cache')) return;
  $user=$app->getIdentity(); if (!$user || !$user->id || $user->guest || $user->block) return;
  $file=JPATH_SITE.'/components/com_uddeim/uddeim.api.php'; if (!is_readable($file)) return;
  try {
   require_once $file; $api=new \uddeIMAPI();
   if (($api->getConfiguration()->templatedir??'')!=='modern' || !method_exists($api,'getInboxSummary')) return;
   $summary=$api->getInboxSummary(10); if ($summary===null) return;
   $this->mode=$this->params->get('display_mode','menu') === 'panel' ? 'panel' : 'menu';
   $active=$app->getInput()->getInt('udde_inbox',0)===1;
   $selected=$app->getInput()->getInt('udde_preview',0); $preview=null;
   foreach ($summary['items'] as $item) { if ($selected && $selected===(int)$item['id']) { $preview=$api->getMessage((int)$user->id,$selected); break; } }
   if ($preview && ((int)$preview->toid!==(int)$user->id || $preview->archived || $preview->held)) $preview=null;
   $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
   $nl=str_starts_with($app->getLanguage()->getTag(),'nl');
   $labels=$nl?['Privéberichten','ongelezen','Inbox','Verzonden','Archief','Prullenbak','Nieuw bericht','Geen berichten','Terug naar forum']:['Private messages','unread','Inbox','Sent','Archive','Trash','New message','No messages','Back to forum'];
   $forum=clone Uri::getInstance(); $forum->delVar('udde_preview'); $forum->delVar('udde_inbox');
   $uri=clone $forum; $uri->setVar('udde_inbox',1);
   $this->menu='<li class="nav-item udde-kunena-menu'.($active?' active':'').'"><a class="nav-link'.($active?' active':'').'"'.($active?' aria-current="page"':'').' href="'.$e($uri->toString(['path','query'])).'">Inbox ('.(int)$summary['unread'].')</a></li>';
   if ($this->mode==='menu' && !$active) return;
   $h='<section class="udde-kunena-panel" aria-label="'.$e($labels[0]).'"><details'.(($selected||$active)?' open':'').'><summary>'.$e($labels[0]).' <span class="udde-kunena-count">'.(int)$summary['unread'].' '.$e($labels[1]).'</span></summary><div class="udde-kunena-grid"><nav aria-label="'.$e($labels[0]).'">';
   foreach (['inbox','outbox','archive','trashcan','compose'] as $i=>$box) $h.='<a href="'.$e($api->getLinkToBox($box,2)).'">'.$e($labels[$i+2]).'</a>';
   if ($this->mode==='menu') $h.='<a class="udde-kunena-back" href="'.$e($forum->toString(['path','query'])).'">'.$e($labels[8]).'</a>';
   $h.='</nav><div><h3>'.$e($labels[2]).'</h3><ul>';
   if (!$summary['items']) $h.='<li>'.$e($labels[7]).'</li>';
   $zone=$user->getTimezone();
   foreach ($summary['items'] as $item) { $date=new Date($item['timestamp']); $date->setTimezone($zone); $uri=clone Uri::getInstance(); $uri->setVar('udde_preview',(int)$item['id']); $h.='<li>'.$this->avatar((int)($item['sender_id']??0)).'<a class="'.($item['unread']?'udde-kunena-unread':'').'" href="'.$e($item['url']).'">'.$e($item['sender']).'</a><time datetime="'.gmdate('c',$item['timestamp']).'">'.$e($date->format('Y-m-d H:i',true)).'</time><a class="udde-kunena-preview-link" href="'.$e($uri->toString(['path','query'])).'" aria-label="'.$e(($nl?'Voorbeeld':'Preview').': '.$item['sender'].', '.$date->format('Y-m-d H:i',true)).'">'.($nl?'Voorbeeld':'Preview').'</a></li>'; }
   $h.='</ul></div><aside class="udde-kunena-preview"><h3>'.($nl?'Berichtvoorbeeld':'Message preview').'</h3>';
   if ($preview) { $h.='<strong>'.$e($preview->fromname).'</strong><p class="udde-kunena-text">'.$e($preview->text ?? ($nl?'Open het bericht om het wachtwoord in te voeren.':'Open the message to enter its password.')).'</p>'; }
   else { $h.='<p>'.($nl?'Kies een bericht.':'Select a message.').'</p>'; }
   $this->panel=$h.'</aside></div></details></section>';
   $app->getDocument()->getWebAssetManager()->registerAndUseStyle('uddeim.kunena.panel','plg_system_uddeimmodern/panel.css');
   $app->setHeader('Cache-Control','private, no-store, max-age=0',true);
  } catch (\Throwable $error) { $this->panel=''; $this->menu=''; $this->log($error); }
 }
 /** The forum must keep working without the inbox. The reason is in the log of uddeIM. */
 private function log(\Throwable $error): void {
  if (class_exists(\Uddeim\Component\Uddeim\Site\Service\Fault::class)) \Uddeim\Component\Uddeim\Site\Service\Fault::log($error,'plg_system_uddeimmodern');
 }
 private function avatar(int $id): string {
  $fallback='<span class="udde-kunena-avatar" aria-hidden="true">&#9679;</span>';
  if ($id<=0) return $fallback;
  try {
   $url=\Kunena\Forum\Libraries\User\KunenaUser::getInstance($id)->getAvatarURL('thumb', 36);
   if (!$url || preg_match('~[\x00-\x20]~', $url) || str_starts_with($url,'//')) return $fallback;
   $parts=parse_url($url);
   if ($parts===false || isset($parts['scheme']) && !in_array(strtolower($parts['scheme']),['http','https'],true)) return $fallback;
   if (isset($parts['host']) && strcasecmp($parts['host'],Uri::getInstance()->getHost())!==0) return $fallback;
   return '<img class="udde-kunena-avatar" width="36" height="36" alt="" src="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">';
  } catch (\Throwable $error) { return $fallback; }
 }
 public function insertPanel(): void {
  if ($this->panel==='' && $this->menu==='') return;
  $app=$this->getApplication(); $body=$app->getBody();
  if ($this->mode==='menu') {
   $body=preg_replace_callback('~(<div\b[^>]*\bid=["\']offcanvasKunena["\'][^>]*>.*?<ul\b[^>]*class=["\'][^"\']*navbar-nav[^"\']*["\'][^>]*>)~is',fn($m)=>$m[1].$this->menu,$body,1,$count);
   if (!$count || !is_string($body)) return;
   $app->setBody($body); // The Inbox link stays when the forum view cannot be replaced below.
  }
  if ($this->mode==='menu' && $this->panel!=='') {
   // Preserve the native navigation, replace the forum view rather than hiding it.
   try {
    $legacy = !class_exists(\Dom\HTMLDocument::class);
    if ($legacy) {
     $doc = new \DOMDocument('1.0', 'UTF-8');
     if (!$doc->loadHTML($body, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET)) return;
    } else {
     $doc=\Dom\HTMLDocument::createFromString($body, LIBXML_NOERROR);
    }
    $root=$doc->getElementById('kunena');
    $menu=$doc->getElementById('offcanvasKunena');
    if (!$root || !$menu) return;
    $nav=$menu;
    while ($nav->parentNode && $nav->parentNode!==$root) $nav=$nav->parentNode;
    if ($nav->parentNode!==$root || $nav->localName!=='nav') return;
    // Kunena 8 sets its color scheme in a script next to the navigation, and has a second bar on phones that opens the menu.
    $keep=static function($child) use ($nav): bool {
     if ($child===$nav || in_array($child->localName,['script','style'],true)) return true;
     if ($child->localName!=='nav') return false;
     foreach ($child->getElementsByTagName('button') as $button) if ($button->getAttribute('data-bs-target')==='#offcanvasKunena') return true;
     return false;
    };
    foreach (iterator_to_array($root->childNodes) as $child) if (!$keep($child)) $root->removeChild($child);
    // The inbox is open, so the forum page below it is no longer the current menu item.
    $own=null;
    foreach ($nav->getElementsByTagName('li') as $li) if (str_contains((string)$li->getAttribute('class'),'udde-kunena-menu')) { $own=$li; break; }
    foreach (['li','a'] as $tag) foreach ($root->getElementsByTagName($tag) as $node) {
     if ($own && ($node===$own || $node->parentNode===$own)) continue;
     if ($node->hasAttribute('class')) $node->setAttribute('class',trim(preg_replace('~(^|\s)(active|current)(?=\s|$)~','',$node->getAttribute('class'))));
     $node->removeAttribute('aria-current');
    }
    $fragment=$doc->createElement('div');
    if ($legacy) {
     $panelDoc = new \DOMDocument('1.0', 'UTF-8');
     if (!$panelDoc->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$this->panel.'</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET)) return;
     foreach ($panelDoc->getElementsByTagName('body')->item(0)->childNodes as $child) $fragment->appendChild($doc->importNode($child, true));
    } else {
     $fragment->innerHTML=$this->panel;
    }
    $root->appendChild($fragment);
    $app->setBody($doc->saveHTML());
   } catch (\Throwable $error) { $this->log($error); }
   return;
  }
  $body=preg_replace_callback('~<div\b[^>]*\bid=["\']kunena["\'][^>]*>~i',fn($m)=>$m[0].$this->panel,$body,1);
  if (is_string($body)) $app->setBody($body);
 }
}
