<?php
require_once __DIR__ . '/includes/bootstrap.php';
auditar('logout', 'sessao', user()['id'] ?? null);
$_SESSION = [];
session_destroy();
redirect('login.php');
