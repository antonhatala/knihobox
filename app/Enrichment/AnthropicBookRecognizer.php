<?php

declare(strict_types=1);

namespace App\Enrichment;

use Anthropic\Beta\Messages\BetaBase64ImageSource;
use Anthropic\Beta\Messages\BetaBase64ImageSource\MediaType;
use Anthropic\Beta\Messages\BetaImageBlockParam;
use Anthropic\Beta\Messages\BetaMessageParam;
use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlockParam;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Category\Category;
use JsonException;

final class AnthropicBookRecognizer implements BookRecognizer
{
	public const string Model = 'claude-opus-5-6';

	private const string FallbackBeta = 'server-side-fallback-2026-07-01';

	private const int MaxTokens = 16000;

	private const string Instructions = <<<'TXT'
		Pomáháš vést osobní seznam přečtených knih. Odpověz jen podle zadaného schématu.

		Kategorie: vyber právě jednu kategorii z tohoto seznamu a do pole category napiš přesně její název.
		Nová kategorie je výjimka: navrhni ji jen tehdy, když kniha do žádné ze seznamu opravdu nepatří. Když se nabízí
		blízká kategorie ze seznamu, zvol ji (beletrie bez jasnějšího zařazení patří do kategorie Román). Pro novou
		kategorii nastav new_category na true a jako category napiš krátký český název.

		Pole category_phrase je 4. pád množného čísla, který doplní větu „Nejčastěji čteš …“. U kategorie ze seznamu použij
		frázi uvedenou za dvojtečkou.

		Název a autory piš tak, jak jsou na obálce. Autory piš v obvyklém českém zápisu (jméno a příjmení).

		Seznam kategorií (název: fráze):
		%s
		TXT;

	private const string DescribeInstructions = <<<'TXT'
		Urči kategorii a readable nastav na true.
		Do title napiš název vydání se správnou diakritikou a velkými písmeny. Název nepřekládej: když je v seznamu
		v jiném jazyce než česky, nech ho v tom jazyce.
		Do authors napiš autory v obvyklém zápisu (jméno a příjmení), každého zvlášť. Když autor není uvedený, doplň ho
		jen u knihy, kterou podle názvu bezpečně poznáš, jinak vrať prázdný seznam.
		Knihu, kterou nepoznáš, nech s názvem a autorem tak, jak jsou zadané, a nic nevymýšlej.
		TXT;

	public function __construct(
		private readonly Client $client,
	) {
	}

	public function recognizePhoto(string $imagePath, array $categories): Recognition
	{
		$data = @file_get_contents($imagePath);
		if ($data === false) {
			throw new PermanentEnrichmentException('Fotka chybí.');
		}

		$mediaType = MediaType::tryFrom((string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($data));
		if ($mediaType === null) {
			throw new PermanentEnrichmentException('Fotka má nepodporovaný formát.');
		}

		$recognition = $this->send($categories, [
			BetaImageBlockParam::with(source: BetaBase64ImageSource::with(data: base64_encode($data), mediaType: $mediaType)),
			BetaTextBlockParam::with(text: 'Na fotce je obálka knihy. Přečti název a autory. Když obálka nejde přečíst, nastav readable na false a title na null.'),
		]);

		if (!$recognition->readable || $recognition->title === null || trim($recognition->title) === '') {
			throw new PermanentEnrichmentException('Obálku nejde přečíst.');
		}

		return $recognition;
	}

	public function describe(string $title, ?string $author, array $categories): Recognition
	{
		$text = "Kniha ze seznamu přečtených knih.\nNázev: {$title}\nAutor: " . ($author ?? 'neuveden') . "\n\n" . self::DescribeInstructions;

		return $this->send($categories, [BetaTextBlockParam::with(text: $text)]);
	}

	/**
	 * @param list<Category> $categories
	 * @param list<BetaImageBlockParam|BetaTextBlockParam> $content
	 */
	private function send(array $categories, array $content): Recognition
	{
		try {
			$message = $this->client->beta->messages->create(
				maxTokens: self::MaxTokens,
				messages: [BetaMessageParam::with(role: 'user', content: $content)],
				model: self::Model,
				fallbacks: 'default',
				outputConfig: ['effort' => Effort::HIGH, 'format' => ['type' => 'json_schema', 'schema' => RecognitionSchema::get()]],
				system: sprintf(self::Instructions, $this->categoryList($categories)),
				betas: [self::FallbackBeta],
			);
		} catch (APIConnectionException $e) {
			throw new RetryableEnrichmentException('Claude: ' . $e::class);
		} catch (APIStatusException $e) {
			$status = $e->status ?? 0;
			$retryable = $status === 408 || $status === 409 || $status === 429 || $status >= 500;
			throw $retryable
				? new RetryableEnrichmentException("Claude: HTTP {$status}")
				: new PermanentEnrichmentException("Claude: HTTP {$status}");
		}

		$stopReason = $message->stopReason;
		if ($stopReason === 'refusal') {
			throw new PermanentEnrichmentException('Claude: refusal');
		}

		if ($stopReason !== 'end_turn' && $stopReason !== 'stop_sequence') {
			throw new RetryableEnrichmentException('Claude: ' . ($stopReason ?? 'bez stop_reason'));
		}

		$text = null;
		foreach ($message->content as $block) {
			if (($block->type ?? null) === 'text' && property_exists($block, 'text')) {
				$text = $block->text;
				break;
			}
		}

		if (!is_string($text)) {
			throw new RetryableEnrichmentException('Claude: odpověď bez textu');
		}

		return $this->parse($text);
	}

	private function parse(string $json): Recognition
	{
		try {
			$data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			throw new RetryableEnrichmentException('Claude: neplatný JSON');
		}

		if (
			!is_array($data)
			|| !is_bool($data['readable'] ?? null)
			|| !(is_string($data['title'] ?? null) || ($data['title'] ?? null) === null)
			|| !is_array($data['authors'] ?? null)
			|| !is_string($data['category'] ?? null)
			|| !is_string($data['category_phrase'] ?? null)
			|| !is_bool($data['new_category'] ?? null)
		) {
			throw new RetryableEnrichmentException('Claude: odpověď neodpovídá schématu');
		}

		$authors = array_values(array_filter(
			array_map(static fn(mixed $a): string => is_string($a) ? trim($a) : '', $data['authors']),
			static fn(string $a): bool => $a !== '',
		));

		return new Recognition(
			$data['readable'],
			is_string($data['title']) ? trim($data['title']) : null,
			$authors,
			trim($data['category']),
			trim($data['category_phrase']),
			$data['new_category'],
		);
	}

	/** @param list<Category> $categories */
	private function categoryList(array $categories): string
	{
		return implode("\n", array_map(static fn(Category $c): string => "- {$c->name}: {$c->phrase}", $categories));
	}
}
