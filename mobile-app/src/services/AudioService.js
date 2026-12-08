import { createAudioPlayer, setAudioModeAsync } from 'expo-audio';

class AudioService {
  constructor() {
    this.soundInstance = null;
    this.statusCallback = null;
    this.playbackStatus = {
      isPlaying: false,
      positionMillis: 0,
      durationMillis: 0,
      isLoading: false,
      rate: 1.0,
      didJustFinish: false,
    };
    this.currentUri = null;
    this.subscription = null;

    // Pastikan Audio mode diatur untuk mendukung pemutaran yang tepat di iOS/Android
    setAudioModeAsync({
      playsInSilentMode: true,
      shouldPlayInBackground: true,
    }).catch(err => console.warn('Gagal mengatur mode audio:', err));
  }

  /**
   * Set callback to receive playback status updates.
   */
  setStatusCallback(callback) {
    this.statusCallback = callback;
  }

  /**
   * Handle updates from expo-audio player status.
   */
  _onPlaybackStatusUpdate = (status) => {
    if (status.isLoaded) {
      this.playbackStatus = {
        isPlaying: status.playing,
        positionMillis: Math.round((status.currentTime || 0) * 1000),
        durationMillis: Math.round((status.duration || 0) * 1000),
        isLoading: status.isBuffering || false,
        rate: status.playbackRate || 1.0,
        didJustFinish: status.didJustFinish || false,
      };

      if (status.didJustFinish) {
        // Stop audio and reset position when finished
        this.unload();
      }
    } else {
      if (status.error) {
        console.error(`Playback error: ${status.error}`);
      }
      this.playbackStatus.isLoading = status.isBuffering || true;
    }

    if (this.statusCallback) {
      this.statusCallback({ ...this.playbackStatus });
    }
  };

  /**
   * Load and play an audio from URL.
   * @param {string} uri
   */
  async loadAndPlay(uri) {
    try {
      this.playbackStatus.isLoading = true;
      if (this.statusCallback) this.statusCallback({ ...this.playbackStatus });

      if (this.soundInstance) {
        await this.unload();
      }

      this.currentUri = uri;
      
      // Create new player with the URI source
      const player = createAudioPlayer(uri);
      
      // Configure player options if needed, then play
      player.playbackRate = this.playbackStatus.rate;
      
      // Listen to status updates
      this.subscription = player.addListener('playbackStatusUpdate', this._onPlaybackStatusUpdate);
      
      this.soundInstance = player;
      
      // Start playing
      player.play();
    } catch (error) {
      console.error('Gagal memuat audio:', error);
      this.playbackStatus.isLoading = false;
      if (this.statusCallback) this.statusCallback({ ...this.playbackStatus });
      throw error;
    }
  }

  /**
   * Play the current audio.
   */
  async play() {
    if (this.soundInstance) {
      this.soundInstance.play();
    }
  }

  /**
   * Pause the current audio.
   */
  async pause() {
    if (this.soundInstance) {
      this.soundInstance.pause();
    }
  }

  /**
   * Seek to a specific position (in milliseconds).
   * @param {number} positionMillis
   */
  async seek(positionMillis) {
    if (this.soundInstance) {
      const positionSeconds = positionMillis / 1000;
      this.soundInstance.seekTo(positionSeconds);
    }
  }

  /**
   * Skip forward by delta (default 10 seconds).
   */
  async skipForward(seconds = 10) {
    if (this.soundInstance) {
      const currentPosSeconds = (this.playbackStatus.positionMillis / 1000);
      const newPos = currentPosSeconds + seconds;
      await this.seek(newPos * 1000);
    }
  }

  /**
   * Skip backward by delta (default 10 seconds).
   */
  async skipBackward(seconds = 10) {
    if (this.soundInstance) {
      const currentPosSeconds = (this.playbackStatus.positionMillis / 1000);
      const newPos = currentPosSeconds - seconds;
      await this.seek(newPos * 1000);
    }
  }

  /**
   * Change playback speed rate.
   * @param {number} rate - e.g. 1.0, 1.25, 1.5, 2.0
   */
  async setRate(rate) {
    this.playbackStatus.rate = rate;
    if (this.soundInstance) {
      this.soundInstance.playbackRate = rate;
    } else {
      if (this.statusCallback) this.statusCallback({ ...this.playbackStatus });
    }
  }

  /**
   * Unload sound instance.
   */
  async unload() {
    try {
      if (this.subscription) {
        this.subscription.remove();
        this.subscription = null;
      }
      if (this.soundInstance) {
        this.soundInstance.release();
        this.soundInstance = null;
      }
      this.currentUri = null;
      this.playbackStatus = {
        isPlaying: false,
        positionMillis: 0,
        durationMillis: 0,
        isLoading: false,
        rate: this.playbackStatus.rate, // keep user rate preference
        didJustFinish: false,
      };
      if (this.statusCallback) this.statusCallback({ ...this.playbackStatus });
    } catch (err) {
      console.warn('Gagal melakukan unload audio:', err);
    }
  }
}

// Export singleton instance
export default new AudioService();
