<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
flash('A guia de transporte das encomendas a fornecedor foi retirada: é o fornecedor quem a emite. Usa a nota de encomenda.', 'erro');
redirect('encomendas.php');
