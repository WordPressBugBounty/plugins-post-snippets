/*

Using Jquery for post snippet save button design

*/

jQuery(document).ready(function($){

    // editor code of css and js save button design
	if ($('#ps_option_meta_box').length) {
		$(".save-button-area").css({"display":"block",
			"margin-top":"-22px",
		});
	}
	// editor code save button functionality
	if( $('#pspro_snippet_shortcode').is(':checked') && $('.notice-error').length==0) {
		$('.save-button-area').css({'margin-top':'-2px'});
	}
	// change margin of save button on checkbox click
	$('#pspro_snippet_shortcode').on('click', function(){
		if( $(this).is(':checked') && $("#pspro_edit_shotcode_text").length!=0) {
			$(".save-button-area").css({"margin-top":"-2px"});
		}
		else if($(this).is(':checked')==false) {
			$(".save-button-area").css({"margin-top":"-48px"});
		}
	})

});
