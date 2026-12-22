<?php
/*
 * Pika Discovery Layer
 * Copyright (C) 2026  Marmot Library Network
 *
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
 * Report template files which are referenced by code but do not exist. Smarty 5 makes a missing template fatal.
 *
 * Usage: php install/find_missing_templates.php [-v]
 *
 * Extracts every *.tpl string from the PHP files (and literal {include file=...} from the templates of every
 * theme), and looks for each in themes/responsive, then themes/default, matching case exactly. An include in a
 * library theme may also be satisfied by that theme.
 * -v also lists the references with a variable part that do resolve to at least one file.
 */

if (PHP_SAPI !== 'cli'){
	exit;
}

$web     = dirname(__DIR__) . '/vufind/web';
$themes  = "$web/interface/themes";
$verbose = in_array('-v', $argv);

/** @return string[] paths of the files with this extension below $dir, relative to $dir */
function listFiles(string $dir, string $extension, array $skip = []): array{
	$files    = [];
	$iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
		fn($file) => !($file->isDir() && in_array($file->getFilename(), $skip))
	));
	foreach ($iterator as $file){
		if ($file->getExtension() === $extension){
			$files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($dir) + 1);
		}
	}
	sort($files);
	return $files;
}

// Exact-case lists, because file_exists() ignores case on Windows drives while the servers do not
$themeFiles = [];
foreach (scandir($themes) as $theme){
	if ($theme[0] !== '.' && is_dir("$themes/$theme")){
		$themeFiles[$theme] = array_flip(listFiles("$themes/$theme", 'tpl'));
	}
}
$fallback = $themeFiles['responsive'] + ($themeFiles['default'] ?? []);

/** Collapse "Module/../Other/file.tpl" */
function normalizePath(string $path): string{
	$parts = [];
	foreach (explode('/', ltrim($path, '/')) as $part){
		if ($part === '..'){
			array_pop($parts);
		}elseif ($part !== '.' && $part !== ''){
			$parts[] = $part;
		}
	}
	return implode('/', $parts);
}

/**
 * Find the *.tpl strings in a PHP file, with the call they are an argument of.
 * A variable part of a string (interpolated or concatenated) is represented by *.
 */
function extractReferences(string $code): array{
	$tokens     = array_values(array_filter(PhpToken::tokenize($code), fn($t) => !$t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
	$count      = count($tokens);
	$calls      = []; // stack of open brackets
	$function   = '';
	$references = [];

	for ($i = 0; $i < $count; $i++){
		$token = $tokens[$i];
		$text  = $token->text;

		if ($token->is(T_FUNCTION) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is(T_STRING)){
			$function = $tokens[$i + 1]->text;
		}

		if ($text === '(' || $text === '['){
			$name     = '';
			$receiver = '';
			if ($text === '(' && $i > 0 && $tokens[$i - 1]->is(T_STRING)){
				$name = $tokens[$i - 1]->text;
				if ($i > 2 && $tokens[$i - 2]->is([T_OBJECT_OPERATOR, T_DOUBLE_COLON])){
					$receiver = $tokens[$i - 3]->text;
				}
			}
			$calls[] = ['name' => $name, 'receiver' => $receiver, 'argument' => 0, 'first' => null];
			continue;
		}
		if ($text === ')' || $text === ']'){
			array_pop($calls);
			continue;
		}
		if ($text === ',' && $calls){
			$calls[array_key_last($calls)]['argument']++;
			continue;
		}

		$string = null;
		$line   = $token->line;
		if ($token->is(T_CONSTANT_ENCAPSED_STRING)){
			$string = substr($text, 1, -1);
			if ($calls && $calls[array_key_last($calls)]['first'] === null){
				$calls[array_key_last($calls)]['first'] = $string;
			}
		}elseif ($text === '"'){
			// interpolated string: gather the parts up to the closing quote
			$string = '';
			for ($i++; $i < $count && $tokens[$i]->text !== '"'; $i++){
				if ($tokens[$i]->is(T_ENCAPSED_AND_WHITESPACE)){
					$string .= $tokens[$i]->text;
				}elseif (!str_ends_with($string, '*')){
					$string .= '*';
				}
			}
		}
		if ($string === null || !str_ends_with($string, '.tpl')){
			continue;
		}

		// Walk back over concatenations, ie 'Admin/' . $name . '.tpl'
		$start = $token->text === '"' ? null : $i;
		while ($start !== null && $start > 1 && $tokens[$start - 1]->text === '.'){
			$previous = $tokens[$start - 2];
			if ($previous->is(T_CONSTANT_ENCAPSED_STRING)){
				$string = substr($previous->text, 1, -1) . $string;
				$start  -= 2;
			}else{
				$string = '*' . $string;
				// skip over the whole expression to the next . on the left, if any
				$depth = 0;
				for ($start -= 2; $start > 0; $start--){
					$t = $tokens[$start]->text;
					if ($t === ')' || $t === ']'){
						$depth++;
					}elseif ($t === '(' || $t === '['){
						if ($depth === 0){
							break;
						}
						$depth--;
					}elseif ($depth === 0 && in_array($t, ['.', '=', ',', '?', ':', 'return', ';'])){
						break;
					}
				}
				$start++;
			}
		}

		// the innermost enclosing function call
		$call = null;
		for ($c = count($calls) - 1; $c >= 0; $c--){
			if ($calls[$c]['name'] !== ''){
				$call = $calls[$c];
				break;
			}
		}
		$references[] = ['template' => $string, 'line' => $line, 'call' => $call, 'function' => $function];
	}
	return $references;
}

/**
 * The paths, relative to a theme, that would satisfy a reference; any one of them existing is enough.
 */
function candidatePaths(array $reference, string $file): array{
	$template = $reference['template'];
	$module   = preg_match('#^services/([^/]+)/#', $file, $matches) ? $matches[1] : null;
	if ($module === null || str_starts_with($template, '*')){
		return [normalizePath($template)];
	}

	$call   = $reference['call'];
	$name   = $call['name'] ?? '';
	$isThis = in_array($call['receiver'] ?? '', ['$this', 'parent', 'self', 'static']);
	// main-content.tpl prefixes the module to whatever is the page template
	$isPageTemplate = ($name === 'setTemplate')
		|| ($name === 'display' && $isThis && $call['argument'] === 0)
		|| ($name === 'assign' && $call['first'] === 'pageTemplate');
	if ($isPageTemplate){
		return [normalizePath("$module/$template")];
	}
	if (in_array($name, ['display', 'fetch', 'assign']) || str_contains($template, '/')){
		return [normalizePath($template)];
	}
	// bare name with no telling context, ie assigned to a variable first
	return [normalizePath("$module/$template"), normalizePath($template)];
}

function findFiles(array $candidates, array $files): array{
	foreach ($candidates as $candidate){
		if (str_contains($candidate, '*')){
			$pattern = '#^' . str_replace('\*', '.*', preg_quote($candidate, '#')) . '$#';
			$matched = preg_grep($pattern, array_keys($files));
			if ($matched){
				return array_values($matched);
			}
		}elseif (isset($files[$candidate])){
			return [$candidate];
		}
	}
	return [];
}

$references = [];
foreach (listFiles($web, 'php', ['interface']) as $file){
	foreach (extractReferences(file_get_contents("$web/$file")) as $reference){
		$references[] = ['candidates' => candidatePaths($reference, $file), 'source' => "$file:{$reference['line']}", 'function' => $reference['function'], 'group' => 'php'];
	}
}
foreach (array_keys($themeFiles) as $theme){
	foreach (array_keys($themeFiles[$theme] ?? []) as $file){
		$code = file_get_contents("$themes/$theme/$file");
		// blank out comments but keep the line numbers
		$code = preg_replace_callback('#\{\*.*?\*\}#s', fn($m) => str_repeat("\n", substr_count($m[0], "\n")), $code);
		// A file name holding a $variable is assigned by PHP (checked above) or has a variable part
		preg_match_all('#\{include\s[^}]*?file=(["\']?)([^"\'\s}]+\.tpl)\1#', $code, $matches, PREG_OFFSET_CAPTURE);
		foreach ($matches[2] as [$template, $offset]){
			$template     = preg_replace('#`[^`]*`|\{?\$\w+\}?#', '*', $template);
			$line         = substr_count($code, "\n", 0, $offset) + 1;
			$references[] = ['candidates' => [normalizePath($template)], 'source' => "interface/themes/$theme/$file:$line", 'function' => '', 'group' => 'tpl', 'theme' => $theme];
		}
	}
}

$missing = [];
$dynamic = [];
foreach ($references as $reference){
	// a theme's own templates may include files which only that theme has
	$found = findFiles($reference['candidates'], $fallback + ($themeFiles[$reference['theme'] ?? 'responsive']));
	$name  = $reference['candidates'][0];
	if (!$found){
		$missing[$reference['group']][$name][] = $reference['source'] . ($reference['function'] ? " ({$reference['function']})" : '');
	}elseif (str_contains($name, '*')){
		$dynamic[$name] = [$reference['source'], count($found)];
	}
}

echo count($references) . " template references checked\n";
foreach (['php' => 'referenced from PHP', 'tpl' => 'included only from templates'] as $group => $heading){
	$list = $missing[$group] ?? [];
	if ($group === 'tpl'){
		$list = array_diff_key($list, $missing['php'] ?? []);
	}
	ksort($list);
	echo "\n== Missing templates $heading: " . count($list) . " ==\n";
	foreach ($list as $name => $sources){
		$overrides = array_keys(array_filter($themeFiles, fn($files) => findFiles([$name], $files)));
		echo "$name" . ($overrides ? '   [exists only in: ' . implode(', ', $overrides) . ']' : '') . "\n";
		foreach ($sources as $source){
			echo "    $source\n";
		}
	}
}
if ($verbose){
	ksort($dynamic);
	echo "\n== Variable names with at least one match; check the values by hand ==\n";
	foreach ($dynamic as $name => [$source, $matches]){
		echo "$name ($matches files)  $source\n";
	}
}
