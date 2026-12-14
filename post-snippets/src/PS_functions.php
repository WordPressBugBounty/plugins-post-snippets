<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * @return  gutenbergBlocks
 * removing post-snippet-block from gutenberg Editor for custom post type when exclude form custom editor is unchecked.
 * @since post-snippet 4.0
 */
function post_snippets_exclude_block_from_editor( $allowed_blocks, $editor_context ) {
    
   
        $blocks = WP_Block_Type_Registry::get_instance()->get_all_registered();
        unset($blocks['greentreelabs/post-snippets-block']);
 
        return array_keys( $blocks );
    
}


add_filter('post_snippets_snippets_list','post_snippets_remove_inactive_snippets');

function post_snippets_remove_inactive_snippets($snippets) {
	$active_snippets = array();
	foreach($snippets as $key => $snippet) {
		
	        if($snippet['snippet_status']==true) {
				
			array_push($active_snippets, $snippets[$key]);

		}
	}
	
	return $active_snippets;

}