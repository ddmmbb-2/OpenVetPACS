<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
function legacy_study_supported(string $modalities):bool {
    // CT/MR are outside the embedded viewer scope. Preserve original files and downloads.
    return !preg_match('/(?:^|[,\\\\])\s*(?:CT|MR|MRI)\s*(?:$|[,\\\\])/i', $modalities);
}
function legacy_viewer_uid(string $path):string {
    if (!preg_match('~^/viewer/([0-9.]+)/?$~D', $path, $m)) throw new InvalidArgumentException('閱片路徑錯誤');
    return uid($m[1]);
}
function legacy_viewer_ready():bool {return is_file(ROOT.'/public/ohif/ohif1.03_min.js') && filesize(ROOT.'/public/ohif/ohif1.03_min.js')>0;}
