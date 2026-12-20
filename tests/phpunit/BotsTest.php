<?php
/**
 * Proves the bundled bot list and the matching of a user agent (SPEC F5, F7).
 *
 * @package Performant\LlmsTxt
 */

namespace Performant\LlmsTxt\Tests;

require_once dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/llms-lab.php';

use Performant\LlmsTxt\Bots;
use WP_UnitTestCase;

/**
 * Covers the list, its texts and match().
 */
class BotsTest extends WP_UnitTestCase {

	private const GPTBOT_UA = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.4; +https://openai.com/gptbot';

	/**
	 * The table of SPEC F5: key => token, operator, group, ua.
	 *
	 * @return array<string,array<int,string|null>>
	 */
	private function table(): array {
		return array(
			'gptbot'               => array( 'GPTBot', 'OpenAI', 'training', 'GPTBot' ),
			'claudebot'            => array( 'ClaudeBot', 'Anthropic', 'training', 'ClaudeBot' ),
			'google-extended'      => array( 'Google-Extended', 'Google', 'training', null ),
			'applebot-extended'    => array( 'Applebot-Extended', 'Apple', 'training', null ),
			'meta-externalagent'   => array( 'meta-externalagent', 'Meta', 'training', 'meta-externalagent' ),
			'amazonbot'            => array( 'Amazonbot', 'Amazon', 'training', 'Amazonbot' ),
			'ccbot'                => array( 'CCBot', 'Common Crawl', 'training', 'CCBot' ),
			'oai-searchbot'        => array( 'OAI-SearchBot', 'OpenAI', 'search', 'OAI-SearchBot' ),
			'claude-searchbot'     => array( 'Claude-SearchBot', 'Anthropic', 'search', 'Claude-SearchBot' ),
			'perplexitybot'        => array( 'PerplexityBot', 'Perplexity', 'search', 'PerplexityBot' ),
			'amzn-searchbot'       => array( 'Amzn-SearchBot', 'Amazon', 'search', 'Amzn-SearchBot' ),
			'meta-webindexer'      => array( 'meta-webindexer', 'Meta', 'search', 'meta-webindexer' ),
			'chatgpt-user'         => array( 'ChatGPT-User', 'OpenAI', 'user', 'ChatGPT-User' ),
			'claude-user'          => array( 'Claude-User', 'Anthropic', 'user', 'Claude-User' ),
			'perplexity-user'      => array( 'Perplexity-User', 'Perplexity', 'user', 'Perplexity-User' ),
			'amzn-user'            => array( 'Amzn-User', 'Amazon', 'user', 'Amzn-User' ),
			'meta-externalfetcher' => array( 'meta-externalfetcher', 'Meta', 'user', 'meta-externalfetcher' ),
		);
	}

	public function test_list_equals_the_spec_table(): void {
		$this->assertSame( array_keys( $this->table() ), Bots::keys() );
		$this->assertCount( 17, Bots::keys() );
		foreach ( $this->table() as $key => $row ) {
			$bot = Bots::LIST[ $key ];
			$this->assertSame( $row, array( $bot['token'], $bot['operator'], $bot['group'], $bot['ua'] ), $key );
			$this->assertStringStartsWith( 'https://', $bot['url'], $key );
		}
	}

	public function test_fifteen_have_a_ua_and_none_contains_another(): void {
		$uas = array_values( array_filter( array_column( Bots::LIST, 'ua' ) ) );
		$this->assertCount( 15, $uas );
		foreach ( $uas as $i => $a ) {
			foreach ( $uas as $j => $b ) {
				if ( $i !== $j ) {
					$this->assertFalse( stripos( $a, $b ), "$a contains $b" );
				}
			}
		}
	}

	public function test_match(): void {
		$this->assertSame( 'gptbot', Bots::match( self::GPTBOT_UA ) );
		$this->assertSame( 'gptbot', Bots::match( 'GPTBOT/1.0' ) );
		foreach ( perfllms_lab_user_agents() as $key => $ua ) {
			$this->assertSame( $key, Bots::match( $ua ), $key );
		}
		$this->assertCount( 15, perfllms_lab_user_agents() );
		foreach ( array( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36', '', 'Googlebot/2.1', 'Applebot/0.1' ) as $ua ) {
			$this->assertNull( Bots::match( $ua ), $ua );
		}
	}

	public function test_sentences(): void {
		$expected = array(
			'gptbot'               => 'Collects content that may be used to train its models',
			'claudebot'            => 'Collects content that could be used for model training',
			'google-extended'      => 'A token, not a crawler: controls use for training Gemini models and for grounding outside Search. Does not change inclusion or ranking in Google Search',
			'applebot-extended'    => 'A token, not a crawler: opts content out of training Apple\'s models. Pages can still appear in Apple\'s search results',
			'meta-externalagent'   => 'Crawls for training AI models or improving products',
			'amazonbot'            => 'Improves Amazon\'s products; may be used to train Amazon\'s AI models',
			'ccbot'                => 'Builds an open collection of crawl data that anyone can use',
			'oai-searchbot'        => 'Finds pages to show in ChatGPT search. A site that opts out does not appear in ChatGPT search answers',
			'claude-searchbot'     => 'Indexes pages for search results in Claude. Blocking it may reduce the site\'s visibility there',
			'perplexitybot'        => 'Finds and links pages in Perplexity\'s search results; not used for model training',
			'amzn-searchbot'       => 'Search in Amazon products such as Alexa; not used for model training',
			'meta-webindexer'      => 'Improves Meta AI\'s search results; allowing it helps Meta cite and link the site',
			'chatgpt-user'         => 'Fetches a page when a ChatGPT user asks. The operator says robots.txt rules may not apply to it',
			'claude-user'          => 'Fetches a page when a Claude user asks. Blocking it stops Claude reading the page for that user',
			'perplexity-user'      => 'Fetches a page when a Perplexity user asks. The operator says it generally ignores robots.txt',
			'amzn-user'            => 'Fetches a page for a user\'s question. The operator says it may not follow every robots.txt rule',
			'meta-externalfetcher' => 'Fetches a link a user asked for. The operator says it may bypass robots.txt',
		);
		foreach ( $expected as $key => $text ) {
			$this->assertSame( $text, Bots::sentence( $key ), $key );
		}
		$this->assertCount( 17, $expected );
		$this->assertSame( '', Bots::sentence( 'nope' ) );
	}

	public function test_groups(): void {
		$groups = Bots::groups();
		$this->assertSame( array( 'training', 'search', 'user' ), array_keys( $groups ) );
		$this->assertSame( 'Training', $groups['training']['heading'] );
		$this->assertSame( 'AI search', $groups['search']['heading'] );
		$this->assertSame( 'Asked by a person', $groups['user']['heading'] );
		$this->assertSame( 'Bots that collect pages to train AI models or to build data sets', $groups['training']['description'] );
		$this->assertSame( 'Bots that find pages so an AI assistant can link to them. Asking these to stay away takes the site out of that assistant\'s search', $groups['search']['description'] );
		$this->assertSame( 'Fetches made when someone asks an assistant about a page. Several operators say robots.txt may not apply', $groups['user']['description'] );
	}
}
