'use_strict';

/**
 * Fade Out Element
 */
function fadeOut(el) {
    el.style.opacity = 1;

    (function fade() {
        if ((el.style.opacity -= .1) < 0) {
            el.style.display = 'none';
        } else {
            requestAnimationFrame(fade);
        }
    })();
}



/**
 * Fade In Element
 */
function fadeIn(el, display) {
    el.style.opacity = 0;

    el.style.display = display || 'inline-block';
    (function fade() {
        var val = parseFloat(el.style.opacity);
        if (!((val += .1) > 1)) {
            el.style.opacity = val;
            requestAnimationFrame(fade);
        }
    })();
}



/**
 * onDOMLoaded routines
 */
document.addEventListener('DOMContentLoaded', () => {
    if (document.querySelector('.vote5-button')) {
        [].forEach.call(document.querySelectorAll('.vote5-button'), (vote5Button) => {
            vote5Button.addEventListener('click', (event) => {
                event.preventDefault();

                const request = new XMLHttpRequest();
                const postId = vote5Button.dataset.postId;

                document.querySelector('#vote5-' + postId + ' .counter').innerHTML = '...';

                /**/
                request.open('POST', vote5_ajax_var.ajaxurl, true);
                request.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
                request.send('action=vote5_ajax_action&postId=' + postId);
                request.onreadystatechange = (event) => {
                    let xhr = event.target;

                    if (xhr.readyState === 4 && xhr.status === 200) {
                        let msg = xhr.responseText.split('|');

                        let response = msg[0],
                            counter = msg[1];

                        document.querySelector('#vote5-' + postId + ' .counter').innerText = counter;

                        if (parseInt(response, 10) === 0) {
                            fadeIn(vote5Button.querySelector('.vote5-status'));
                            vote5Button.querySelector('.vote5-status').innerText = vote5_ajax_var.msg_thankyou;

                            setTimeout(() => {
                                vote5Button.querySelector('.vote5-status').innerText = '';

                                //fadeOut(vote5Button.querySelector('.vote5-status'));
                            }, 3000);
                        } else if (parseInt(response, 10) === 1) {
                            fadeIn(vote5Button.querySelector('.vote5-status'));
                            vote5Button.querySelector('.vote5-status').innerText = vote5_ajax_var.msg_restricted;

                            setTimeout(() => {
                                vote5Button.querySelector('.vote5-status').innerText = '';

                                //fadeOut(vote5Button.querySelector('.vote5-status'));
                            }, 3000);
                        }
                    }
                }
            });
        });
    }
});
