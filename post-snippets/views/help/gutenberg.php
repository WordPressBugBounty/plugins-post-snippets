<?php 
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<h2><?php esc_html_e('Setup Gutenberg Block', 'post-snippets'); ?></h2>

<ul>
  <li><?php esc_html_e('Go to Post/Pages', 'post-snippets'); ?></li>
  <li><?php esc_html_e('Add New or edit existing Post/Pages', 'post-snippets'); ?></li>
  <li><?php esc_html_e('Click on the + icon and insert Post Snippets block', 'post-snippets'); ?>
    <ul >
        <li style="list-style-type: none;"><img src="<?php echo esc_url( plugins_url( 'assets/img/help/gutenberg-block1.png', \PostSnippets::FILE ) ); ?>" /></li>
    </ul>
  </li>
  <li><?php esc_html_e('You can find the created snippet from the drop-down menu', 'post-snippets'); ?>
    <ul>
        <li style="list-style-type: none;"><img src="<?php echo esc_url( plugins_url( 'assets/img/help/gutenberg-block2.png', \PostSnippets::FILE ) ); ?>" /></li>
    </ul>
  </li>
  <li><?php esc_html_e('Select any snippet', 'post-snippets'); ?></li>
  <li><?php esc_html_e('Click on the Publish button', 'post-snippets'); ?></li>
  <li><?php esc_html_e('Click on the view page link', 'post-snippets'); ?></li>
  <li><?php esc_html_e('See the snippet result on the frontend', 'post-snippets'); ?></li>
</ul>