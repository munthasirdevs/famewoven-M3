document.addEventListener('DOMContentLoaded', () => {
  const video = document.getElementById('brand-showcase-video');
  const wrapper = document.getElementById('brand-video-wrapper');
  const playButton = document.getElementById('brand-video-play-btn');
  const soundButton = document.getElementById('brand-video-sound-btn');

  if (!video || !wrapper || !playButton || !soundButton) return;

  const soundState = document.getElementById('sound-state');
  const soundDot = document.getElementById('sound-dot');
  const mutedIcon = document.getElementById('sound-icon-muted');
  const unmutedIcon = document.getElementById('sound-icon-unmuted');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let playWhenVisible = !reducedMotion.matches;

  function playVideo() {
    if (video.dataset.src) {
      video.src = video.dataset.src;
      delete video.dataset.src;
    }

    // A playback policy may decline autoplay. The Play button stays available.
    video.play().catch(() => {});
  }

  function updatePlayButton() {
    playButton.textContent = video.paused ? 'Play video' : 'Pause video';
  }

  function updateSoundButton() {
    soundButton.setAttribute('aria-pressed', String(!video.muted));
    soundState.textContent = video.muted ? 'Muted' : 'On';
    soundDot.classList.toggle('bg-[#9AA391]', video.muted);
    soundDot.classList.toggle('bg-[#D4F54F]', !video.muted);
    mutedIcon.classList.toggle('hidden', !video.muted);
    unmutedIcon.classList.toggle('hidden', video.muted);
  }

  video.addEventListener('play', updatePlayButton);
  video.addEventListener('pause', updatePlayButton);
  video.addEventListener('volumechange', updateSoundButton);

  playButton.addEventListener('click', () => {
    playWhenVisible = video.paused;
    if (playWhenVisible) {
      playVideo();
    } else {
      video.pause();
    }
  });

  soundButton.addEventListener('click', () => {
    video.muted = !video.muted;
  });

  reducedMotion.addEventListener('change', ({ matches }) => {
    if (matches) {
      playWhenVisible = false;
      video.pause();
    }
  });

  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(([entry]) => {
      if (entry.isIntersecting && entry.intersectionRatio >= 0.25 && playWhenVisible) {
        playVideo();
      } else {
        video.pause();
      }
    }, { threshold: 0.25 });

    observer.observe(wrapper);
  }

  playButton.hidden = false;
  soundButton.hidden = false;
});
