import * as FileSystem from 'expo-file-system';
import AsyncStorage from '@react-native-async-storage/async-storage';

const OFFLINE_KEYS = 'bps_austat_offline_docs';

class OfflineManager {
  /**
   * Get list of downloaded documents from storage.
   */
  async getDownloadedList() {
    try {
      const data = await AsyncStorage.getItem(OFFLINE_KEYS);
      return data ? JSON.parse(data) : {};
    } catch (error) {
      console.error('Gagal mengambil daftar unduhan luring:', error);
      return {};
    }
  }

  /**
   * Save downloaded list.
   */
  async _saveDownloadedList(list) {
    try {
      await AsyncStorage.setItem(OFFLINE_KEYS, JSON.stringify(list));
    } catch (error) {
      console.error('Gagal menyimpan daftar unduhan luring:', error);
    }
  }

  /**
   * Check if a document is downloaded.
   * @param {string} uuid
   */
  async isDownloaded(uuid) {
    try {
      const list = await this.getDownloadedList();
      if (!list[uuid]) return false;

      // Cek apakah file fisik benar-benar ada di local filesystem
      const fileUri = this.getLocalUri(uuid);
      const fileInfo = await FileSystem.getInfoAsync(fileUri);
      return fileInfo.exists;
    } catch (error) {
      return false;
    }
  }

  /**
   * Get local file URI for a document.
   * @param {string} uuid
   */
  getLocalUri(uuid) {
    return `${FileSystem.documentDirectory}audio_${uuid}.mp3`;
  }

  /**
   * Download audio file with progress callbacks.
   * @param {Object} document - document data object
   * @param {function} onProgress - callback (fraction: 0 to 1)
   */
  async downloadAudio(document, onProgress) {
    const { uuid, mp3_url } = document;
    if (!mp3_url) throw new Error('URL MP3 tidak tersedia');

    const localUri = this.getLocalUri(uuid);
    
    // Callback progress tracker
    const callback = (downloadProgress) => {
      const progress =
        downloadProgress.totalBytesWritten /
        downloadProgress.totalBytesExpectedToWrite;
      if (onProgress) {
        onProgress(Math.max(0, Math.min(progress, 1)));
      }
    };

    const downloadResumable = FileSystem.createDownloadResumable(
      mp3_url,
      localUri,
      {},
      callback
    );

    try {
      const result = await downloadResumable.downloadAsync();
      if (result && result.status === 200) {
        // Simpan metadata ke AsyncStorage agar dapat dimuat saat offline
        const list = await this.getDownloadedList();
        list[uuid] = {
          uuid: document.uuid,
          title: document.title,
          type: document.type,
          year: document.year,
          audio_duration_formatted: document.audio_duration_formatted,
          downloadedAt: new Date().toISOString(),
          localPath: result.uri,
        };
        await this._saveDownloadedList(list);
        return result.uri;
      } else {
        throw new Error(`Download failed with HTTP status ${result?.status}`);
      }
    } catch (error) {
      console.error('Proses download audio luring gagal:', error);
      // Bersihkan jika ada sisa file rusak
      try {
        await FileSystem.deleteAsync(localUri, { idempotent: true });
      } catch (err) {}
      throw error;
    }
  }

  /**
   * Delete downloaded audio.
   * @param {string} uuid
   */
  async deleteAudio(uuid) {
    try {
      const localUri = this.getLocalUri(uuid);
      // Hapus file fisik
      await FileSystem.deleteAsync(localUri, { idempotent: true });

      // Hapus dari indeks AsyncStorage
      const list = await this.getDownloadedList();
      if (list[uuid]) {
        delete list[uuid];
        await this._saveDownloadedList(list);
      }
      return true;
    } catch (error) {
      console.error(`Gagal menghapus audio luring ${uuid}:`, error);
      throw error;
    }
  }
}

export default new OfflineManager();
