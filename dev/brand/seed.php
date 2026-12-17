<?php
/**
 * Demo data for the wordpress.org screenshots (run with `wp eval-file`). Prints JSON ids.
 * `wp eval-file dev/brand/seed.php cleanup <form> <page>` removes it again.
 *
 * @package Formline
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.DB.DirectDatabaseQuery

use Formline\Entries\Repository;
use Formline\Forms\FormRepository;
use Formline\Templates\Templates;

if ( isset( $args[0] ) && 'cleanup' === $args[0] ) {
	global $wpdb;
	$form_id = (int) $args[1];
	$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}formline_entries WHERE form_id = %d", $form_id ) );
	( new Repository() )->delete( array_map( 'intval', $ids ) );
	wp_delete_post( $form_id, true );
	wp_delete_post( (int) $args[2], true );
	echo 'cleaned';
	return;
}

$schema                    = Templates::all()['contact']['schema'];
$schema['fields'][0]       = array(
	'id'       => 'f_head01',
	'type'     => 'heading',
	'title'    => 'Contact us',
	'subtitle' => 'We usually reply within one business day.',
);
$topic                     = array(
	'id'       => 'f_topi01',
	'type'     => 'select',
	'name'     => 'topic',
	'label'    => 'Topic',
	'required' => true,
	'options'  => array( 'Sales', 'Support', 'Partnerships' ),
);
$schema['fields']          = array_merge( array_slice( $schema['fields'], 0, 3 ), array( $topic ), array_slice( $schema['fields'], 3 ) );
$schema['fields'][1]['width'] = '1/2';
$schema['fields'][2]['width'] = '1/2';
$schema['style']           = array( 'preset' => 'soft-card' );

$form_id = ( new FormRepository() )->create( 'Contact us', $schema, 'publish' );
$page_id = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Contact',
		'post_content' => '<!-- wp:paragraph --><p>Questions about an order, a partnership or anything else? Send us a message.</p><!-- /wp:paragraph --><!-- wp:formline/form {"formId":' . (int) $form_id . '} /-->',
	)
);

$people = array(
	array( 'Ana Souza', 'ana.souza@example.com', 'Sales', 'Do you offer discounts for nonprofits? We are a small team of five.' ),
	array( 'James Carter', 'james@example.org', 'Support', 'The confirmation email went to spam. Anything we can do on our side?' ),
	array( 'Lena Fischer', 'lena.fischer@example.net', 'Partnerships', 'We run a design studio and would love to talk about a referral program.' ),
	array( 'Kenji Watanabe', 'kenji@example.com', 'Sales', 'Can we pay yearly by invoice?' ),
	array( 'Priya Nair', 'priya.nair@example.com', 'Support', 'How do I add a file upload field to an existing form?' ),
	array( 'Mateo Rossi', 'mateo.rossi@example.it', 'Sales', 'Is there a lifetime plan?' ),
);
global $wpdb;
$repo = new Repository();
foreach ( $people as $i => $p ) {
	$entry_id = $repo->create(
		$form_id,
		array(
			'f_name01' => $p[0],
			'f_mail01' => $p[1],
			'f_topi01' => $p[2],
			'f_msg001' => $p[3],
		),
		array( 'source_url' => get_permalink( $page_id ) )
	);
	$when = gmdate( 'Y-m-d H:i:s', time() - ( $i * 5 + 1 ) * HOUR_IN_SECONDS );
	$wpdb->update( $wpdb->prefix . 'formline_entries', array( 'created_at' => $when, 'updated_at' => $when, 'status' => $i > 2 ? 'read' : 'new' ), array( 'id' => $entry_id ) );
}

echo wp_json_encode( array( 'form' => $form_id, 'page' => $page_id ) );
