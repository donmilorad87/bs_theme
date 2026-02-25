<?php

namespace BSCustom\Widgets;

use WP_Widget;
use BSCustom\Multilang\TranslationService;

class ContactPointWidget extends WP_Widget {

    const MAX_FIELDS = 10;

    public function __construct() {
        parent::__construct(
            'bs_contact_point',
            __( 'BS Custom: Contact Point', 'ct-custom' ),
            array(
                'description' => __( 'Displays contact point data from admin settings.', 'ct-custom' ),
            )
        );
    }

    public function widget( $args, $instance ) {
        assert( is_array( $args ), 'Widget args must be an array' );
        assert( is_array( $instance ), 'Widget instance must be an array' );

        $raw     = get_option( 'bs_custom_contact_point', '' );
        $contact = ! empty( $raw ) ? json_decode( $raw, true ) : array();

        if ( ! is_array( $contact ) ) {
            $contact = array();
        }

        $company   = isset( $contact['company'] ) ? $contact['company'] : '';
        $telephone = isset( $contact['telephone'] ) ? $contact['telephone'] : '';
        $fax       = isset( $contact['fax_number'] ) ? $contact['fax_number'] : '';
        $email     = isset( $contact['email'] ) ? $contact['email'] : '';
        $address   = isset( $contact['address'] ) && is_array( $contact['address'] ) ? $contact['address'] : array();

        $street  = isset( $address['street_address'] ) ? $address['street_address'] : '';
        $number  = isset( $address['street_number'] ) ? $address['street_number'] : '';
        $city    = isset( $address['city'] ) ? $address['city'] : '';
        $state   = isset( $address['state'] ) ? $address['state'] : '';
        $postal  = isset( $address['postal_code'] ) ? $address['postal_code'] : '';
        $country = isset( $address['country'] ) ? $address['country'] : '';

        $line1       = trim( $number . ' ' . $street );
        $line2_parts = array_filter( array( $postal, $city ) );
        $has_address = $line1 || $line2_parts || $state || $country;

        echo $args['before_widget'];

        if ( ! empty( $instance['title'] ) ) {
            echo $args['before_title'] . esc_html( TranslationService::resolve_raw( $instance['title'] ) ) . $args['after_title'];
        }

        echo '<div class="bs-wcp bs-cp">';

        // Company
        echo '<p class="bs-wcp-co bs-cp-co' . ( $company ? '' : ' bs-cp-h' ) . '">';
        echo '<span class="bs-wcp-lb">' . esc_html__( 'Company:', 'ct-custom' ) . '</span> ';
        echo '<span class="bs-cp-co-v">' . esc_html( $company ) . '</span>';
        echo '</p>';

        // Address — always rendered, hidden when empty
        echo '<address class="bs-wcp-ad mb16 bs-cp-ad' . ( $has_address ? '' : ' bs-cp-h' ) . '">';
        echo '<span class="bs-wcp-st bs-cp-st' . ( $line1 ? '' : ' bs-cp-h' ) . '">' . esc_html( $line1 ) . '</span>';
        echo '<br>';
        echo '<span class="bs-wcp-ci bs-cp-ci' . ( $line2_parts ? '' : ' bs-cp-h' ) . '">' . esc_html( implode( ' ', $line2_parts ) ) . '</span>';
        echo '<br>';
        echo '<span class="bs-wcp-sta bs-cp-sta' . ( $state ? '' : ' bs-cp-h' ) . '">' . esc_html( $state ) . '</span>';
        echo '<br>';
        echo '<span class="bs-wcp-ct bs-cp-ct' . ( $country ? '' : ' bs-cp-h' ) . '">' . esc_html( $country ) . '</span>';
        echo '</address>';

        // Contact list — always rendered
        echo '<ul class="bs-wcp-ls m0 p0">';

        // Phone
        echo '<li class="bs-wcp-it mb4 bs-cp-ph' . ( $telephone ? '' : ' bs-cp-h' ) . '">';
        echo '<span class="bs-wcp-lb">' . esc_html__( 'Phone:', 'ct-custom' ) . '</span> ';
        echo '<a class="bs-cp-ph-l" href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $telephone ) ) . '"><span class="bs-cp-ph-v">' . esc_html( $telephone ) . '</span></a>';
        echo '</li>';

        // Fax
        echo '<li class="bs-wcp-it mb4 bs-cp-fx' . ( $fax ? '' : ' bs-cp-h' ) . '">';
        echo '<span class="bs-wcp-lb">' . esc_html__( 'Fax:', 'ct-custom' ) . '</span> ';
        echo '<span class="bs-cp-fx-v">' . esc_html( $fax ) . '</span>';
        echo '</li>';

        // Email
        echo '<li class="bs-wcp-it mb4 bs-cp-em' . ( $email ? '' : ' bs-cp-h' ) . '">';
        echo '<span class="bs-wcp-lb">' . esc_html__( 'Email:', 'ct-custom' ) . '</span> ';
        echo '<a class="bs-cp-em-l" href="mailto:' . esc_attr( $email ) . '"><span class="bs-cp-em-v">' . esc_html( $email ) . '</span></a>';
        echo '</li>';

        echo '</ul>';

        echo '</div>';

        echo $args['after_widget'];
    }

    public function form( $instance ) {
        assert( is_array( $instance ) || empty( $instance ), 'Instance must be an array or empty' );
        assert( is_object( $this ), 'Widget must be initialized' );

        $title = isset( $instance['title'] ) ? $instance['title'] : '';
        ?>
        <div class="ct-wtp-field">
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">
                <?php esc_html_e( 'Title:', 'ct-custom' ); ?>
            </label>
            <div class="ct-wtp">
                <input
                    class="widefat ct-wtp__target"
                    id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
                    name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
                    type="text"
                    value="<?php echo esc_attr( $title ); ?>"
                >
                <button type="button" class="button ct-wtp__pick-btn"><?php esc_html_e( 'Pick Key', 'ct-custom' ); ?></button>
                <div class="ct-wtp__dropdown" style="display:none;">
                    <input type="text" class="ct-wtp__search widefat" placeholder="<?php esc_attr_e( 'Search keys...', 'ct-custom' ); ?>">
                    <ul class="ct-wtp__key-list"></ul>
                </div>
            </div>
        </div>
        <p class="description">
            <?php esc_html_e( 'Contact data is read from BS Custom Theme > Contact Point settings.', 'ct-custom' ); ?>
        </p>
        <?php
    }

    public function update( $new_instance, $old_instance ) {
        assert( is_array( $new_instance ), 'New instance must be an array' );
        assert( is_array( $old_instance ), 'Old instance must be an array' );

        $instance          = array();
        $instance['title'] = sanitize_text_field( $new_instance['title'] );

        return $instance;
    }
}
