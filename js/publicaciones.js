    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.pub-media-video-box video').forEach((vid) => {
            vid.addEventListener('loadedmetadata', () => {
                if (!Number.isFinite(vid.currentTime) || vid.currentTime === 0) {
                    try {
                        const destino = Math.min(0.5, (vid.duration || 1) * 0.1);
                        if (destino > 0) vid.currentTime = destino;
                    } catch (_) {}
                }
            });
        });
    });