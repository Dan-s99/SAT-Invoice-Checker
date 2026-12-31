<?php
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['app' => 'cotejo-cfdi', 'sample' => (bool) getenv('COTEJO_SAMPLE')]);
