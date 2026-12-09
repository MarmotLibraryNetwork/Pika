<?php
/*
 * Pika Discovery Layer
 * Copyright (C) 2026  Marmot Library Network
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * Compile every Smarty template in every theme, to catch template errors
 * before they reach a server. Smarty 5 refuses to compile a template that uses
 * an unregistered modifier, function or block plugin, and in production that
 * shows up only as a blank or broken page. Run by CI (.github/workflows/ci.yml).
 *
 * Templates are compiled by absolute path, so a template that a library theme
 * overrides is compiled once for each theme that has it. Compiled output goes
 * to a temporary directory and is thrown away. Nothing is rendered, so no
 * config, database or Solr is needed.
 *
 * Usage:
 *   php compileTemplates.php [theme ...]
 *     eg: php compileTemplates.php              # all themes
 *     eg: php compileTemplates.php responsive   # one theme
 *
 * Exits 0 when every template compiles; exits 1 otherwise.
 */

if (PHP_SAPI !== 'cli'){
	http_response_code(403);
	die('CLI only');
}

define('ROOT_DIR', __DIR__);
chdir(ROOT_DIR);
// Composer's vendor dir is /usr/share/composer/vendor on servers; CI points
// COMPOSER_VENDOR_DIR elsewhere and sets PIKA_COMPOSER_AUTOLOAD to match.
$autoload = getenv('PIKA_COMPOSER_AUTOLOAD') ?: '/usr/share/composer/vendor/autoload.php';
require_once $autoload;
require_once ROOT_DIR . '/sys/Interface.php';

use Smarty\Smarty;

$themesDir = ROOT_DIR . '/interface/themes';
$themes    = array_slice($argv, 1);
if (empty($themes)){
	$themes = array_map('basename', glob("$themesDir/*", GLOB_ONLYDIR));
}

$compileDir = sys_get_temp_dir() . '/pika-template-check-' . getmypid();
if (!mkdir($compileDir) && !is_dir($compileDir)){
	fwrite(STDERR, "Could not create {$compileDir}\n");
	exit(1);
}

$smarty = new Smarty();
$smarty->setCompileDir($compileDir);
$smarty->setCaching(Smarty::CACHING_OFF);
UInterface::registerPikaPlugins($smarty, ROOT_DIR);

$compiled = 0;
$failures = [];
foreach ($themes as $theme){
	$themeDir = "$themesDir/$theme";
	if (!is_dir($themeDir)){
		$failures[] = "$theme: no such theme";
		continue;
	}
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($themeDir, FilesystemIterator::SKIP_DOTS));
	foreach ($files as $file){
		if ($file->getExtension() !== 'tpl'){
			continue;
		}
		$path = $file->getPathname();
		try {
			$template = $smarty->createTemplate('file:' . $path);
			$template->compileTemplateSource();
			$compiled++;
		} catch (Throwable $e){
			$failures[] = substr($path, strlen(ROOT_DIR) + 1) . ': ' . $e->getMessage();
		}
	}
}

// Clean up the compiled output
$cleanup = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($compileDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($cleanup as $item){
	$item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
}
rmdir($compileDir);

echo "Compiled {$compiled} templates in " . count($themes) . " theme(s).\n";
if (!empty($failures)){
	foreach ($failures as $failure){
		// GitHub Actions turns ::error:: lines into annotations
		echo (getenv('GITHUB_ACTIONS') ? '::error::' : 'ERROR: ') . $failure . "\n";
	}
	echo count($failures) . " template(s) failed to compile.\n";
	exit(1);
}
exit(0);
