<?php

[$script, $destination, $revision] = $argv;
$composerFile = $destination.'/composer.json';
$app = json_decode(file_get_contents($composerFile), true, flags: JSON_THROW_ON_ERROR);
$package = json_decode(file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);
$package['version'] = '4.0.0-RC1';
$package['dist'] = ['type' => 'zip', 'url' => 'file://'.$destination.'/molecule.zip', 'reference' => $revision];
$app['repositories'][] = ['type' => 'package', 'package' => $package];
$app['require'][$package['name']] = $package['version'];
file_put_contents($composerFile, json_encode($app, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
