{* Compound Audio Viewer - Multiple audio objects with single player *}

{* Audio Player *}
<div class="archive-compound-player-wrapper">
    <audio class="archive-audio-player" id="compound-audio-player" controls crossorigin="">
        {* Tracks will be dynamically loaded via JavaScript *}
    </audio>
    <div id="compound-vtt-text" class="archive-caption archive-caption--compound">
    </div>
</div>

{* Grid of Audio Items *}
<div class="archive-compound-grid">
    {foreach from=$children item=child name=audioLoop}
        <div class="audio-item archive-compound-item"
             role="button"
             tabindex="0"
             data-audio-url="{$child.audioUrl}"
             data-audio-mime="{$child.audioMime}"
             data-audio-title="{$child.title|escape}"
             data-captions='{if $child.captions}{$child.captions|@json_encode}{else}[]{/if}'
             data-index="{$smarty.foreach.audioLoop.index}"
             data-nid="{$nid|intval}">

            {* Thumbnail *}
            {if $child.thumbnailUrl}
                <div class="archive-audio-item-thumbnail">
                    <img src="{$child.thumbnailUrl}"
                         alt=""
                         class="archive-audio-item-thumbnail-image">
                </div>
            {else}
                <div class="archive-audio-item-thumbnail-placeholder">
                    <svg aria-hidden="true" focusable="false" width="80" height="80" viewBox="0 0 24 24" fill="#ccc">
                        <path d="M12 3v9.28c-.47-.17-.97-.28-1.5-.28C8.01 12 6 14.01 6 16.5S8.01 21 10.5 21c2.31 0 4.2-1.75 4.45-4H15V6h4V3h-7z"/>
                    </svg>
                </div>
            {/if}

            {* Title *}
            <h4 class="archive-compound-item-title">
                {$child.title}
            </h4>

            {* Active indicator *}
            <div class="active-indicator">
                <span aria-hidden="true">▶</span> Now Playing
            </div>
        </div>
    {/foreach}
</div>

{literal}
<script>
(function() {
    const player = document.getElementById('compound-audio-player');
    const vttText = document.getElementById('compound-vtt-text');
    const audioItems = document.querySelectorAll('.audio-item');
    let currentTrack = null;
    let currentCueListener = null;

    // Load audio track
    function loadAudioTrack(item, index) {
        const audioUrl = item.dataset.audioUrl;
        const audioMime = item.dataset.audioMime;
        const nid = item.dataset.nid;
        const captions = JSON.parse(item.dataset.captions || '[]');

        // Store current playback position if switching tracks
        const wasPlaying = !player.paused;

        // Update player source
        player.src = audioUrl;
        player.type = audioMime;

        // Remove existing tracks
        while (player.firstChild) {
            player.removeChild(player.firstChild);
        }

        // Add caption tracks
        if (captions && captions.length > 0) {
            captions.forEach((caption, idx) => {
                const track = document.createElement('track');
                track.kind = 'captions';
                track.src = '/Archive2/AJAX?method=fetchVtt&path=' + encodeURIComponent(caption.filePath) + '&nid=' + encodeURIComponent(nid);
                track.label = caption.langName || 'Captions';
                track.srclang = caption.langCode || 'en';
                if (idx === 0) {
                    track.default = true;
                }
                player.appendChild(track);
            });
        }

        // Load the audio
        player.load();

        // Setup caption display
        setupCaptions();

        // Update active states
        audioItems.forEach(i => {
            i.style.borderColor = '#ddd';
            i.style.boxShadow = 'none';
            i.querySelector('.active-indicator').style.display = 'none';
            i.removeAttribute('aria-current');
        });

        item.style.borderColor = '#666';
        item.style.boxShadow = '0 4px 12px rgba(102, 102, 102, .2)';
        item.querySelector('.active-indicator').style.display = 'block';
        item.setAttribute('aria-current', 'true');

        // Resume playback if was playing
        if (wasPlaying) {
            player.play().catch(e => console.log('Playback prevented:', e));
        }

        currentTrack = index;
    }

    // Setup caption display
    function setupCaptions() {
        // Remove previous listener
        if (currentCueListener && player.textTracks[0]) {
            player.textTracks[0].removeEventListener('cuechange', currentCueListener);
        }

        // Setup new listener if captions exist
        if (player.textTracks && player.textTracks[0]) {
            player.textTracks[0].mode = 'showing';

            currentCueListener = function() {
                if (this.activeCues && this.activeCues.length > 0) {
                    vttText.innerText = this.activeCues[0].text;
                } else {
                    vttText.innerText = '';
                }
            };

            player.textTracks[0].addEventListener('cuechange', currentCueListener);
        }

        // Listen for when user toggles captions on/off (must be on TextTrackList, not individual track)
        if (player.textTracks && player.textTracks.length > 0) {
            player.textTracks.addEventListener('change', function() {
                const track = player.textTracks[0];
                if (track && (track.mode === 'disabled' || track.mode === 'hidden')) {
                    vttText.style.display = 'none';
                } else if (track && track.mode === 'showing' && !player.paused) {
                    vttText.style.display = 'block';
                }
            });
        }
    }

    // Event listeners for caption display
    player.addEventListener('play', function() {
        if (player.textTracks && player.textTracks.length > 0) {
            vttText.style.display = 'block';
        }
    });

    player.addEventListener('pause', function() {
        //vttText.style.display = 'none';
    });

    player.addEventListener('ended', function() {
        vttText.style.display = 'none';
        vttText.innerText = '';

        // Auto-play next track if available
        const nextIndex = currentTrack + 1;
        if (nextIndex < audioItems.length) {
            loadAudioTrack(audioItems[nextIndex], nextIndex);
        }
    });

    // Click and keyboard handlers for audio items
    audioItems.forEach((item, index) => {
        item.addEventListener('click', function() {
            loadAudioTrack(item, index);
        });

        // Keyboard activation, matching native button behavior
        item.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                loadAudioTrack(item, index);
            }
        });

        // Add hover effect
        item.addEventListener('mouseenter', function() {
            if (currentTrack !== index) {
                this.style.borderColor = '#aaa';
                this.style.boxShadow = '0 2px 8px rgba(170, 170, 170, .3)';
            }
        });

        item.addEventListener('mouseleave', function() {
            if (currentTrack !== index) {
                this.style.borderColor = '#ddd';
                this.style.boxShadow = 'none';
            }
        });
    });

    // Load first track by default
    if (audioItems.length > 0) {
        loadAudioTrack(audioItems[0], 0);
    }
})();
</script>
{/literal}
