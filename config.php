<?php
declare(strict_types=1);

/**
 * Configurações do Painel GLPI — TV mode
 * IMPORTANTE: salve este arquivo em UTF-8 sem BOM
 */

// === Banco de Dados ===
$DB_HOST = '127.0.0.1';
$DB_NAME = 'glpi';
$DB_USER = 'glpi';
$DB_PASS = 'PASSWORD';
$DB_PORT = '3306';

// Base URL do GLPI para links dos tickets (ex.: '/glpi' ou vazio se na raiz)
$GLPI_BASE_URL = '';

// Timezone padrão
date_default_timezone_set('America/Sao_Paulo');

// Idiomas suportados (ordem de fallback) e padrão
const SUPPORTED_LANGS = ['es','pt_br','en'];
const DEFAULT_LANG    = 'pt_br';
