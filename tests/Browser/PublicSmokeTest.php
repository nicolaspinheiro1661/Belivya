<?php

test('public page loads without javascript or console errors', function (string $path, string $expectedText) {
    $page = visit($path);

    $page->assertSee($expectedText)
        ->assertNoJavascriptErrors()
        ->assertNoConsoleLogs();
})->with([
    'home' => ['/', 'Sua clínica. Sua gestão.'],
    'pricing' => ['/pricing', 'Frequently asked questions'],
    'docs' => ['/docs', 'User manual'],
    'open-source' => ['/open-source', 'Reproduce the benchmark'],
    'privacy' => ['/privacy', 'Política de Privacidade'],
    'imprint' => ['/imprint', 'Imprint'],
]);

test('the homepage is accessible', function () {
    $page = visit('/');

    // Headless Chrome renders no animation frames: finish the entrance
    // animations so axe audits what visitors actually see.
    $page->script('document.getAnimations().forEach((animation) => { try { animation.finish() } catch (error) { animation.cancel() } })');

    $page->assertNoAccessibilityIssues();
});
