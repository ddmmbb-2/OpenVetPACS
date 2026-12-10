<?php
declare(strict_types=1);
// All administrative routes and mutations are denied server-side, not just hidden.
function web_page_allowed(string $role,string $page):bool {
 return $role==='admin'||($role==='user'&&in_array($page,['studies','viewer','download','study_zip','shares'],true));
}
function web_action_allowed(string $role,string $action):bool {
 return $role==='admin'||($role==='user'&&in_array($action,['logout','share_create','share_expiry','share_revoke'],true));
}
