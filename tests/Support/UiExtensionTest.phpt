<?php

declare(strict_types=1);

use App\Latte\UiExtension;
use Latte\Engine;
use Latte\Loaders\StringLoader;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

function render(string $template, mixed $color): string
{
	$latte = new Engine;
	$latte->setLoader(new StringLoader);
	$latte->addExtension(new UiExtension);

	return $latte->renderToString($template, ['c' => $color]);
}

test('valid hex color is emitted unescaped in style attribute', function (): void {
	Assert::same('<i style="color: #2F6F8F"></i>', render('<i style="color: {$c|cssColor|noescape}"></i>', '#2F6F8F'));
});

test('invalid color falls back to neutral gray', function (): void {
	Assert::same('<i style="color: #D6D3D1"></i>', render('<i style="color: {$c|cssColor|noescape}"></i>', 'red;background:url(x)'));
	Assert::same('#D6D3D1', UiExtension::cssColor(null));
});

test('ink on dark colors is white, on light colors dark', function (): void {
	Assert::same('#FFFFFF', UiExtension::inkOn('#264653'));
	Assert::same('#FFFFFF', UiExtension::inkOn('#9B2226'));
	Assert::same('#222222', UiExtension::inkOn('#E9C46A'));
	Assert::same('#222222', UiExtension::inkOn('#D6D3D1'));
	Assert::same('#222222', UiExtension::inkOn('nesmysl'));
});
