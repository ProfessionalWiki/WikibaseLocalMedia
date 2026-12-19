<?php

declare( strict_types = 1 );

namespace Wikibase\LocalMedia\Tests\Integration;

use DataValues\StringValue;
use File;
use MediaWiki\MainConfigNames;
use MediaWikiIntegrationTestCase;
use MWDebug;
use ParserOptions;
use RepoGroup;
use Wikibase\LocalMedia\Services\InlineImageFormatter;
use Wikibase\LocalMedia\Services\LocalImageLinker;

/**
 * Integration test to replace the RepoGroup service and to override MediaWiki settings.
 *
 * @covers \Wikibase\LocalMedia\Services\InlineImageFormatter
 */
class InlineImageFormatterTest extends MediaWikiIntegrationTestCase {

	private const THUMB_LIMITS = [ 110, 160, 210, 260 ];

	protected function setUp(): void {
		parent::setUp();

		$this->overrideConfigValue( MainConfigNames::ResponsiveImages, false );
		$this->setService( 'RepoGroup', $this->newRepoGroupFindingFile() );
	}

	public function testFileMetadataIncludesDimensions(): void {
		$html = $this->formatMediaFile( ParserOptions::newFromAnon() );

		$this->assertStringContainsString( '800 × 600 pixels', $html );
	}

	public function testFormattingTriggersNoDeprecationWarning(): void {
		$this->failOnDeprecationWarnings();

		$this->expectNotToPerformAssertions();
		$this->formatMediaFile( ParserOptions::newFromAnon() );
	}

	public function testThumbnailHasTheWidthOfTheDefaultThumbnailSize(): void {
		$this->setDefaultThumbSize( 1 );

		$html = $this->formatMediaFile( ParserOptions::newFromAnon() );

		$this->assertStringContainsString( 'width="160"', $html );
	}

	public function testThumbnailHasTheWidthOfThePreferredThumbnailSizeBeforeMediaWiki147(): void {
		if ( version_compare( MW_VERSION, '1.47', '>=' ) ) {
			$this->markTestSkipped( 'MediaWiki 1.47 dropped the preferred thumbnail size from ParserOptions' );
		}

		$this->setDefaultThumbSize( 1 );
		$parserOptions = ParserOptions::newFromAnon();
		// MediaWiki loads saved preferences from the database as strings
		$parserOptions->setThumbSize( '2' );

		$html = $this->formatMediaFile( $parserOptions );

		$this->assertStringContainsString( 'width="210"', $html );
	}

	private function failOnDeprecationWarnings(): void {
		// Settings can hide recent deprecations, and MediaWiki reports each one only once until its log is cleared
		$this->overrideConfigValue( MainConfigNames::DeprecationReleaseLimit, false );
		MWDebug::clearLog();
	}

	private function setDefaultThumbSize( int $thumbSize ): void {
		$this->overrideConfigValue(
			MainConfigNames::DefaultUserOptions,
			[ 'thumbsize' => $thumbSize ] + $this->getConfVar( MainConfigNames::DefaultUserOptions )
		);
	}

	private function formatMediaFile( ParserOptions $parserOptions ): string {
		$formatter = new InlineImageFormatter(
			$parserOptions,
			self::THUMB_LIMITS,
			'en',
			new LocalImageLinker(),
			'commons-media-caption'
		);

		return $formatter->format( new StringValue( 'Jonas-revenge.png' ) );
	}

	private function newRepoGroupFindingFile(): RepoGroup {
		$file = $this->createStub( File::class );
		$file->method( 'transform' )->willReturnCallback(
			fn ( array $params ) => $this->newThumbnail( $params['width'] )
		);
		$file->method( 'getDimensionsString' )->willReturn( '800 × 600 pixels' );
		$file->method( 'getSize' )->willReturn( 12345 );

		$repoGroup = $this->createStub( RepoGroup::class );
		$repoGroup->method( 'findFile' )->willReturn( $file );

		return $repoGroup;
	}

	private function newThumbnail( int $width ): object {
		return new class( $width ) {
			private int $width;

			public function __construct( int $width ) {
				$this->width = $width;
			}

			public function toHtml(): string {
				return '<img src="thumbnail.png" width="' . $this->width . '">';
			}
		};
	}

}
