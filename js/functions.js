jQuery(document).ready(function ($) {
    $('.gs_colorPicker').wpColorPicker();

    // Add nonce to all AJAX requests
    var vote5AdminNonce = vote5AdminVars.nonce;

    $('.ajax_ban').click(function (e) {
        var data = {
            action: 'ajax_ban_action',
            odvm_ip: $(this).attr('data-ip'),
            nonce: vote5AdminNonce
        };

        $.post(ajaxurl, data, function (response) {
            if (response.success) {
                alert(response.data);
            } else {
                alert('Error: ' + response.data);
            }
        });
        fade_vote = $(this).attr('data-vote');
        $('#vote-' + fade_vote).css('background-color', '#fbbdcd');
        e.preventDefault();
    });
    $('.ajax_unban').click(function (e) {
        var data = {
            action: 'ajax_unban_action',
            odvm_ip: $(this).attr('data-ip'),
            nonce: vote5AdminNonce
        };

        $.post(ajaxurl, data, function (response) {
            if (response.success) {
                alert(response.data);
            } else {
                alert('Error: ' + response.data);
            }
        });
        fade_vote = $(this).attr('data-vote');
        $('#vote-' + fade_vote).css('background-color', '#ffffcc');
        e.preventDefault();
    });
    $('.ajax_trash').click(function (e) {
        var data = {
            action: 'ajax_trash_action',
            odvm_post: $(this).attr('data-post'),
            odvm_vote: $(this).attr('data-vote'),
            nonce: vote5AdminNonce
        };

        $.post(ajaxurl, data, function (response) {
            if (response.success) {
                alert(response.data);
                fade_vote = $(this).attr('data-vote');
                $('#vote-' + fade_vote).fadeOut('slow', function () { });
            } else {
                alert('Error: ' + response.data);
            }
        });
        e.preventDefault();
    });
});
