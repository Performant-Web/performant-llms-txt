<?php
/**
 * The bundled list of AI bots and the matching of a user agent (SPEC F5, F7).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt;

/**
 * Knows the 17 listed bots. Nothing is downloaded; the list changes only with a plugin update.
 */
final class Bots {

	/**
	 * Key => token, operator, group, `ua` (null: a token, never sent as a user agent) and the operator's page.
	 */
	public const LIST = array(
		'gptbot'               => array(
			'token'    => 'GPTBot',
			'operator' => 'OpenAI',
			'group'    => 'training',
			'ua'       => 'GPTBot',
			'url'      => 'https://developers.openai.com/api/docs/bots',
		),
		'claudebot'            => array(
			'token'    => 'ClaudeBot',
			'operator' => 'Anthropic',
			'group'    => 'training',
			'ua'       => 'ClaudeBot',
			'url'      => 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
		),
		'google-extended'      => array(
			'token'    => 'Google-Extended',
			'operator' => 'Google',
			'group'    => 'training',
			'ua'       => null,
			'url'      => 'https://developers.google.com/crawling/docs/google-extended',
		),
		'applebot-extended'    => array(
			'token'    => 'Applebot-Extended',
			'operator' => 'Apple',
			'group'    => 'training',
			'ua'       => null,
			'url'      => 'https://support.apple.com/en-us/HT204683',
		),
		'meta-externalagent'   => array(
			'token'    => 'meta-externalagent',
			'operator' => 'Meta',
			'group'    => 'training',
			'ua'       => 'meta-externalagent',
			'url'      => 'https://developers.facebook.com/docs/sharing/webmasters/web-crawlers',
		),
		'amazonbot'            => array(
			'token'    => 'Amazonbot',
			'operator' => 'Amazon',
			'group'    => 'training',
			'ua'       => 'Amazonbot',
			'url'      => 'https://developer.amazon.com/amazonbot',
		),
		'ccbot'                => array(
			'token'    => 'CCBot',
			'operator' => 'Common Crawl',
			'group'    => 'training',
			'ua'       => 'CCBot',
			'url'      => 'https://commoncrawl.org/ccbot',
		),
		'oai-searchbot'        => array(
			'token'    => 'OAI-SearchBot',
			'operator' => 'OpenAI',
			'group'    => 'search',
			'ua'       => 'OAI-SearchBot',
			'url'      => 'https://developers.openai.com/api/docs/bots',
		),
		'claude-searchbot'     => array(
			'token'    => 'Claude-SearchBot',
			'operator' => 'Anthropic',
			'group'    => 'search',
			'ua'       => 'Claude-SearchBot',
			'url'      => 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
		),
		'perplexitybot'        => array(
			'token'    => 'PerplexityBot',
			'operator' => 'Perplexity',
			'group'    => 'search',
			'ua'       => 'PerplexityBot',
			'url'      => 'https://docs.perplexity.ai/guides/bots',
		),
		'amzn-searchbot'       => array(
			'token'    => 'Amzn-SearchBot',
			'operator' => 'Amazon',
			'group'    => 'search',
			'ua'       => 'Amzn-SearchBot',
			'url'      => 'https://developer.amazon.com/amazonbot',
		),
		'meta-webindexer'      => array(
			'token'    => 'meta-webindexer',
			'operator' => 'Meta',
			'group'    => 'search',
			'ua'       => 'meta-webindexer',
			'url'      => 'https://developers.facebook.com/docs/sharing/webmasters/web-crawlers',
		),
		'chatgpt-user'         => array(
			'token'    => 'ChatGPT-User',
			'operator' => 'OpenAI',
			'group'    => 'user',
			'ua'       => 'ChatGPT-User',
			'url'      => 'https://developers.openai.com/api/docs/bots',
		),
		'claude-user'          => array(
			'token'    => 'Claude-User',
			'operator' => 'Anthropic',
			'group'    => 'user',
			'ua'       => 'Claude-User',
			'url'      => 'https://support.claude.com/en/articles/8896518-does-anthropic-crawl-data-from-the-web-and-how-can-site-owners-block-the-crawler',
		),
		'perplexity-user'      => array(
			'token'    => 'Perplexity-User',
			'operator' => 'Perplexity',
			'group'    => 'user',
			'ua'       => 'Perplexity-User',
			'url'      => 'https://docs.perplexity.ai/guides/bots',
		),
		'amzn-user'            => array(
			'token'    => 'Amzn-User',
			'operator' => 'Amazon',
			'group'    => 'user',
			'ua'       => 'Amzn-User',
			'url'      => 'https://developer.amazon.com/amazonbot',
		),
		'meta-externalfetcher' => array(
			'token'    => 'meta-externalfetcher',
			'operator' => 'Meta',
			'group'    => 'user',
			'ua'       => 'meta-externalfetcher',
			'url'      => 'https://developers.facebook.com/docs/sharing/webmasters/web-crawlers',
		),
	);

	/**
	 * The keys, in the table's order.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array_keys( self::LIST );
	}

	/**
	 * The first listed bot whose `ua` is in the User-Agent header, letter case ignored.
	 *
	 * @param string $user_agent The header's value.
	 */
	public static function match( string $user_agent ): ?string {
		if ( '' === $user_agent ) {
			return null;
		}
		foreach ( self::LIST as $key => $bot ) {
			if ( null !== $bot['ua'] && false !== stripos( $user_agent, $bot['ua'] ) ) {
				return $key;
			}
		}
		return null;
	}

	/**
	 * What the operator's page says about a bot (SPEC F5), translated; '' for an unknown key.
	 *
	 * @param string $key A key of the list.
	 */
	public static function sentence( string $key ): string {
		return match ( $key ) {
			'gptbot'               => __( 'Collects content that may be used to train its models', 'performant-llms-txt' ),
			'claudebot'            => __( 'Collects content that could be used for model training', 'performant-llms-txt' ),
			'google-extended'      => __( 'A token, not a crawler: controls use for training Gemini models and for grounding outside Search. Does not change inclusion or ranking in Google Search', 'performant-llms-txt' ),
			'applebot-extended'    => __( 'A token, not a crawler: opts content out of training Apple\'s models. Pages can still appear in Apple\'s search results', 'performant-llms-txt' ),
			'meta-externalagent'   => __( 'Crawls for training AI models or improving products', 'performant-llms-txt' ),
			'amazonbot'            => __( 'Improves Amazon\'s products; may be used to train Amazon\'s AI models', 'performant-llms-txt' ),
			'ccbot'                => __( 'Builds an open collection of crawl data that anyone can use', 'performant-llms-txt' ),
			'oai-searchbot'        => __( 'Finds pages to show in ChatGPT search. A site that opts out does not appear in ChatGPT search answers', 'performant-llms-txt' ),
			'claude-searchbot'     => __( 'Indexes pages for search results in Claude. Blocking it may reduce the site\'s visibility there', 'performant-llms-txt' ),
			'perplexitybot'        => __( 'Finds and links pages in Perplexity\'s search results; not used for model training', 'performant-llms-txt' ),
			'amzn-searchbot'       => __( 'Search in Amazon products such as Alexa; not used for model training', 'performant-llms-txt' ),
			'meta-webindexer'      => __( 'Improves Meta AI\'s search results; allowing it helps Meta cite and link the site', 'performant-llms-txt' ),
			'chatgpt-user'         => __( 'Fetches a page when a ChatGPT user asks. The operator says robots.txt rules may not apply to it', 'performant-llms-txt' ),
			'claude-user'          => __( 'Fetches a page when a Claude user asks. Blocking it stops Claude reading the page for that user', 'performant-llms-txt' ),
			'perplexity-user'      => __( 'Fetches a page when a Perplexity user asks. The operator says it generally ignores robots.txt', 'performant-llms-txt' ),
			'amzn-user'            => __( 'Fetches a page for a user\'s question. The operator says it may not follow every robots.txt rule', 'performant-llms-txt' ),
			'meta-externalfetcher' => __( 'Fetches a link a user asked for. The operator says it may bypass robots.txt', 'performant-llms-txt' ),
			default => '',
		};
	}

	/**
	 * The three groups, in order, with their heading and description.
	 *
	 * @return array<string,array{heading:string,description:string}>
	 */
	public static function groups(): array {
		return array(
			'training' => array(
				'heading'     => __( 'Training', 'performant-llms-txt' ),
				'description' => __( 'Bots that collect pages to train AI models or to build data sets', 'performant-llms-txt' ),
			),
			'search'   => array(
				'heading'     => __( 'AI search', 'performant-llms-txt' ),
				'description' => __( 'Bots that find pages so an AI assistant can link to them. Asking these to stay away takes the site out of that assistant\'s search', 'performant-llms-txt' ),
			),
			'user'     => array(
				'heading'     => __( 'Asked by a person', 'performant-llms-txt' ),
				'description' => __( 'Fetches made when someone asks an assistant about a page. Several operators say robots.txt may not apply', 'performant-llms-txt' ),
			),
		);
	}
}
