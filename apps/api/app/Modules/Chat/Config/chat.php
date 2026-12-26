<?php

return [
    'project_model' => env('LOVINCETRACKER_MODEL', ($_SERVER['HOME'] ?? getenv('HOME')).'/.local/share/lovincetracker/model.json'),
];
