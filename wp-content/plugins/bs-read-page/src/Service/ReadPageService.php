<?php
/**
 * Read-page business logic.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Service;

use BlazingSun\ReadPage\Model\ReadPage;
use RuntimeException;
use Throwable;
use WP_Post;

/**
 * Switches the feature on and off per post, generates the audio in a
 * background job and prepares what the admin box and the public player show.
 */
final class ReadPageService {

	public const CRON_HOOK = 'bs_read_page_generate';

	/**
	 * A job still "processing" after this long is treated as dead
	 * (PHP was killed mid-run) so the editor can start it again.
	 */
	private const STALE_AFTER_SECONDS = 900;
	private const JOB_TIME_LIMIT      = 600;

	/**
	 * Extracted text per post id, so one page view extracts it once.
	 *
	 * @var array<int,string>
	 */
	private array $texts = array();

	/**
	 * Constructor.
	 *
	 * @param SpeechClientInterface $speech    Text-to-speech provider.
	 * @param TextExtractor         $extractor HTML to text.
	 */
	public function __construct(
		private readonly SpeechClientInterface $speech,
		private readonly TextExtractor $extractor
	) {}

	/**
	 * Whether audio can be generated at all (API key present).
	 */
	public function is_configured(): bool {
		return $this->speech->is_configured();
	}

	/**
	 * Whether pages are read by the visitor's browser voice instead of an MP3.
	 */
	public function uses_browser_voice(): bool {
		return Settings::ENGINE_BROWSER === Settings::get()['engine'];
	}

	/**
	 * The text that will be read for a post: title, excerpt and content of
	 * its last saved version. '' when the post does not exist.
	 *
	 * @param int $post_id Post id.
	 */
	public function preview_text( int $post_id ): string {
		if ( ! isset( $this->texts[ $post_id ] ) ) {
			$post                    = get_post( $post_id );
			$this->texts[ $post_id ] = $post instanceof WP_Post ? $this->speakable_text( $post ) : '';
		}

		return $this->texts[ $post_id ];
	}

	/**
	 * Current row of a post; a job that never finished is marked failed first.
	 *
	 * @param int $post_id Post id.
	 */
	public function current( int $post_id ): ReadPage {
		$row     = ReadPage::for_post( $post_id );
		$updated = strtotime( $row->get_updated_at() . ' UTC' );

		if ( ReadPage::STATUS_PROCESSING === $row->get_status() && false !== $updated && time() - $updated > self::STALE_AFTER_SECONDS ) {
			$this->fail( $row, __( 'Audio generation did not finish. Please try again.', 'bs-read-page' ) );
		}

		return $row;
	}

	/**
	 * What the admin box shows for a post.
	 *
	 * @param int $post_id Post id.
	 * @return array{state:bool,status:string,audioUrl:string,error:string}
	 */
	public function admin_view( int $post_id ): array {
		$row = $this->current( $post_id );

		return array(
			'state'    => $row->get_state(),
			'status'   => $row->get_status(),
			'audioUrl' => $this->audio_url( $row ),
			'error'    => $row->get_error_message(),
		);
	}

	/**
	 * Switches the player on or off for a post.
	 *
	 * @param int  $post_id Post id.
	 * @param bool $state   On or off.
	 * @throws RuntimeException When the change could not be saved.
	 */
	public function set_state( int $post_id, bool $state ): void {
		$row = ReadPage::for_post( $post_id );
		$row->set_state( $state );
		$this->save( $row );
		$this->purge_page_cache();
	}

	/**
	 * Reading instructions of one page; empty when the page uses the site-wide ones.
	 *
	 * @param int $post_id Post id.
	 */
	public function instructions( int $post_id ): string {
		return Settings::clean_instructions( get_post_meta( $post_id, Settings::META_INSTRUCTIONS, true ) );
	}

	/**
	 * Stores the reading instructions of one page; empty goes back to the site-wide ones.
	 *
	 * @param int    $post_id      Post id.
	 * @param string $instructions Raw text from the editor.
	 */
	public function set_instructions( int $post_id, string $instructions ): void {
		$instructions = Settings::clean_instructions( $instructions );
		if ( '' === $instructions ) {
			delete_post_meta( $post_id, Settings::META_INSTRUCTIONS );

			return;
		}
		update_post_meta( $post_id, Settings::META_INSTRUCTIONS, $instructions );
	}

	/**
	 * Queues audio generation for a post. The work happens in a WP-Cron job.
	 *
	 * @param int $post_id Post id.
	 * @throws RuntimeException When generation cannot start.
	 */
	public function queue( int $post_id ): void {
		if ( ! $this->is_configured() ) {
			throw new RuntimeException( esc_html__( 'The OpenAI API key is not configured.', 'bs-read-page' ) );
		}
		if ( 'publish' !== get_post_status( $post_id ) ) {
			throw new RuntimeException( esc_html__( 'Publish the page before creating its audio.', 'bs-read-page' ) );
		}

		$row = $this->current( $post_id );
		if ( ReadPage::STATUS_PROCESSING === $row->get_status() ) {
			return;
		}
		$row->set_status( ReadPage::STATUS_PROCESSING );
		$row->set_error_message( '' );
		$this->save( $row );

		wp_schedule_single_event( time(), self::CRON_HOOK, array( $post_id ) );
		spawn_cron();
	}

	/**
	 * The background job: text, speech, file, done. Never throws; a failure
	 * is stored on the row and logged.
	 *
	 * @param int $post_id Post id.
	 */
	public function generate( int $post_id ): void {
		$row = ReadPage::for_post( $post_id );

		try {
			// Many speech requests in a row outlast the default limit; this is a background job.
			set_time_limit( self::JOB_TIME_LIMIT ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged

			$post = get_post( $post_id );
			if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
				throw new RuntimeException( 'Post not found or not published.' );
			}
			$chunks = $this->extractor->chunks( $this->preview_text( $post_id ) );
			if ( array() === $chunks ) {
				throw new RuntimeException( 'The page has no text to read.' );
			}

			$audio        = '';
			$instructions = $this->instructions( $post_id );
			foreach ( $chunks as $chunk ) {
				// MP3 is a stream of independent frames, so the parts can simply be appended.
				$audio .= $this->speech->synthesize( $chunk, $instructions );
			}

			$previous_file = $row->get_audio_file();
			$absolute_path = $this->store_audio( $post_id, $audio );
			$row->set_audio_file( _wp_relative_upload_path( $absolute_path ) );
			$row->set_duration_seconds( $this->measure_duration( $absolute_path ) );
			$row->set_status( ReadPage::STATUS_DONE );
			$row->set_error_message( '' );
			$this->save( $row );

			$this->delete_audio( $previous_file );
			$this->purge_page_cache();
		} catch ( Throwable $error ) {
			$this->fail( $row, $error->getMessage() );
		}
	}

	/**
	 * Removes the row and the audio of a post that is being deleted.
	 *
	 * @param int $post_id Post id.
	 */
	public function forget( int $post_id ): void {
		$row = ReadPage::find_by_post_id( $post_id );
		if ( null === $row ) {
			return;
		}
		$this->delete_audio( $row->get_audio_file() );
		if ( ! $row->delete() ) {
			$this->log( 'Could not delete the row of post ' . $post_id );
		}
	}

	/**
	 * What the public player needs, or null when the post has no player.
	 *
	 * @param int $post_id Post id.
	 * @return array<string,mixed>|null Always has "engine"; then text, voice, rate, pitch (browser) or audioUrl, duration, totalText, schema (openai).
	 */
	public function player_view( int $post_id ): ?array {
		$row  = ReadPage::find_by_post_id( $post_id );
		$post = get_post( $post_id );
		if ( null === $row || ! $row->get_state() || ! $post instanceof WP_Post ) {
			return null;
		}

		if ( $this->uses_browser_voice() ) {
			$settings = Settings::get();
			$text     = $this->preview_text( $post_id );

			return '' === $text ? null : array(
				'engine' => Settings::ENGINE_BROWSER,
				'text'   => $text,
				'voice'  => $settings['browser_voice'],
				'rate'   => $settings['browser_rate'],
				'pitch'  => $settings['browser_pitch'],
			);
		}
		if ( '' === $row->get_audio_file() ) {
			return null;
		}

		return array(
			'engine'    => Settings::ENGINE_OPENAI,
			'audioUrl'  => $this->audio_url( $row ),
			'duration'  => $row->get_duration_seconds(),
			'totalText' => self::format_clock( $row->get_duration_seconds() ),
			'schema'    => $this->schema( $post, $row ),
		);
	}

	/**
	 * Seconds as m:ss (65 becomes "1:05").
	 *
	 * @param int $seconds Seconds.
	 */
	public static function format_clock( int $seconds ): string {
		$seconds = max( 0, $seconds );

		return sprintf( '%d:%02d', intdiv( $seconds, 60 ), $seconds % 60 );
	}

	/**
	 * Schema.org AudioObject for the post's audio.
	 *
	 * @param WP_Post  $post Post.
	 * @param ReadPage $row  Its read-page row.
	 * @return array<string,string>
	 */
	public function schema( WP_Post $post, ReadPage $row ): array {
		$name     = wp_strip_all_tags( get_the_title( $post ) );
		$excerpt  = has_excerpt( $post ) ? wp_strip_all_tags( get_the_excerpt( $post ) ) : '';
		$duration = $row->get_duration_seconds();
		$schema   = array(
			'@context'       => 'https://schema.org',
			'@type'          => 'AudioObject',
			'contentUrl'     => $this->audio_url( $row ),
			'description'    => '' !== $excerpt ? $excerpt : $name,
			'encodingFormat' => 'audio/mpeg',
			'name'           => $name,
		);
		if ( $duration > 0 ) {
			$schema['duration'] = sprintf( 'PT%dM%dS', intdiv( $duration, 60 ), $duration % 60 );
		}

		return $schema;
	}

	/**
	 * Public URL of the row's audio, '' when it has none.
	 *
	 * @param ReadPage $row Row.
	 */
	private function audio_url( ReadPage $row ): string {
		return '' === $row->get_audio_file() ? '' : trailingslashit( wp_upload_dir()['baseurl'] ) . $row->get_audio_file();
	}

	/**
	 * Title, excerpt and rendered content as plain text.
	 *
	 * @param WP_Post $post Post.
	 */
	private function speakable_text( WP_Post $post ): string {
		// Not the_content filters: they would add this plugin's own player (and other page furniture) to the text.
		$parts = array(
			get_the_title( $post ),
			has_excerpt( $post ) ? get_the_excerpt( $post ) : '',
			do_shortcode( do_blocks( $post->post_content ) ),
		);

		return trim( implode( ' ', array_filter( array_map( array( $this->extractor, 'extract' ), $parts ) ) ) );
	}

	/**
	 * Writes the MP3 into the uploads folder.
	 *
	 * @param int    $post_id Post id (used in the file name).
	 * @param string $audio   MP3 bytes.
	 * @return string Absolute path of the new file.
	 * @throws RuntimeException When the file could not be written.
	 */
	private function store_audio( int $post_id, string $audio ): string {
		$upload = wp_upload_bits( sprintf( 'read-page-%d-%d.mp3', $post_id, time() ), null, $audio );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			throw new RuntimeException( 'Could not save the audio file: ' . esc_html( (string) ( $upload['error'] ?? 'unknown error' ) ) );
		}

		return (string) $upload['file'];
	}

	/**
	 * Length of an MP3 in seconds; 0 when it cannot be read.
	 *
	 * @param string $absolute_path File path.
	 */
	private function measure_duration( string $absolute_path ): int {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$meta = wp_read_audio_metadata( $absolute_path );

		return is_array( $meta ) && isset( $meta['length'] ) ? (int) $meta['length'] : 0;
	}

	/**
	 * Deletes an audio file given its path relative to the uploads folder.
	 *
	 * @param string $relative_file Relative path, '' for none.
	 */
	private function delete_audio( string $relative_file ): void {
		if ( '' !== $relative_file ) {
			wp_delete_file( trailingslashit( wp_upload_dir()['basedir'] ) . $relative_file );
		}
	}

	/**
	 * Saves a row or throws.
	 *
	 * @param ReadPage $row Row.
	 * @throws RuntimeException When the database rejected the write.
	 */
	private function save( ReadPage $row ): void {
		if ( ! $row->save() ) {
			throw new RuntimeException( 'Could not save read-page data for post ' . (int) $row->get_post_id() );
		}
	}

	/**
	 * Marks a row failed and logs why.
	 *
	 * @param ReadPage $row    Row.
	 * @param string   $reason What went wrong.
	 */
	private function fail( ReadPage $row, string $reason ): void {
		$this->log( 'Post ' . $row->get_post_id() . ': ' . $reason );
		$row->set_status( ReadPage::STATUS_FAILED );
		$row->set_error_message( $reason );
		if ( ! $row->save() ) {
			$this->log( 'Could not store the failure of post ' . $row->get_post_id() );
		}
	}

	/**
	 * The page HTML is cached as static files by the Blazing Sun theme; drop
	 * them so the player appears, changes or disappears right away.
	 */
	private function purge_page_cache(): void {
		$purge = array( '\BlazingSun\Optimization\StaticCacheGenerator', 'purge' );
		if ( is_callable( $purge ) ) {
			call_user_func( $purge );
		}
	}

	/**
	 * Writes to the PHP error log.
	 *
	 * @param string $message Message.
	 */
	private function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- failures of a background job must leave a trace.
		error_log( '[bs-read-page] ' . $message );
	}
}
