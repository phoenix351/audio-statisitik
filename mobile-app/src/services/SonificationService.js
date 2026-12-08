import { createAudioPlayer } from 'expo-audio';
import * as FileSystem from 'expo-file-system';
import { playSelectionHaptic } from '../utils/haptics';

// Karakter encoding base64 standar
const CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/';

function uint8ToBase64(bytes) {
  let result = '';
  let i;
  const l = bytes.length;
  for (i = 2; i < l; i += 3) {
    result += CHARS[bytes[i - 2] >> 2];
    result += CHARS[((bytes[i - 2] & 3) << 4) | (bytes[i - 1] >> 4)];
    result += CHARS[((bytes[i - 1] & 15) << 2) | (bytes[i] >> 6)];
    result += CHARS[bytes[i] & 63];
  }
  if (i === l + 1) { // 1 sisa byte
    result += CHARS[bytes[i - 2] >> 2];
    result += CHARS[(bytes[i - 2] & 3) << 4];
    result += '==';
  } else if (i === l) { // 2 sisa byte
    result += CHARS[bytes[i - 2] >> 2];
    result += CHARS[((bytes[i - 2] & 3) << 4) | (bytes[i - 1] >> 4)];
    result += CHARS[(bytes[i - 1] & 15) << 2];
    result += '=';
  }
  return result;
}

/**
   * Helper untuk menulis string ke DataView
   */
function writeString(view, offset, string) {
  for (let i = 0; i < string.length; i++) {
    view.setUint8(offset + i, string.charCodeAt(i));
  }
}

/**
 * Membuat berkas WAV PCM biner Mono berisi gelombang sine.
 * @param {number} frequency - Frekuensi suara dalam Hz (misal 440)
 * @param {number} durationSeconds - Durasi nada (misal 0.35)
 */
function generateSineWaveWav(frequency, durationSeconds) {
  const sampleRate = 8000; // Cukup hemat ruang dan performa di HP
  const numSamples = Math.floor(sampleRate * durationSeconds);
  const buffer = new ArrayBuffer(44 + numSamples * 2);
  const view = new DataView(buffer);

  /* RIFF chunk descriptor */
  writeString(view, 0, 'RIFF');
  view.setUint32(4, 36 + numSamples * 2, true); // ukuran file sisa
  writeString(view, 8, 'WAVE');

  /* fmt sub-chunk */
  writeString(view, 12, 'fmt ');
  view.setUint32(16, 16, true); // subchunk size
  view.setUint16(20, 1, true);  // PCM format
  view.setUint16(22, 1, true);  // Mono channel
  view.setUint32(24, sampleRate, true);
  view.setUint32(28, sampleRate * 2, true); // Byte rate
  view.setUint16(32, 2, true);  // Block align
  view.setUint16(34, 16, true); // Bits per sample (16-bit)

  /* data sub-chunk */
  writeString(view, 36, 'data');
  view.setUint32(40, numSamples * 2, true);

  // Generasikan gelombang sinus
  let offset = 44;
  for (let i = 0; i < numSamples; i++) {
    const t = i / sampleRate;
    const sample = Math.sin(2 * Math.PI * frequency * t);
    // Skala ke integer 16-bit signed (-32768 s/d 32767)
    const val = Math.floor(sample * 32767);
    view.setInt16(offset, val, true);
    offset += 2;
  }

  return buffer;
}

class SonificationService {
  constructor() {
    this.soundInstance = null;
    this.isSonifying = false;
  }

  /**
   * Mengonversi urutan nilai statistik menjadi pitch frekuensi linear.
   * Nilai minimal dipetakan ke 261.63 Hz (C4).
   * Nilai maksimal dipetakan ke 523.25 Hz (C5).
   */
  _mapValuesToFrequencies(dataPoints) {
    if (dataPoints.length === 0) return [];
    
    const min = Math.min(...dataPoints);
    const max = Math.max(...dataPoints);
    const range = max - min;

    const minFreq = 261.63; // Nada C4 (sedang-rendah)
    const maxFreq = 523.25; // Nada C5 (tinggi)
    const freqRange = maxFreq - minFreq;

    return dataPoints.map(val => {
      if (range === 0) return 392.00; // Nada G4 (tengah) jika data flat
      const fraction = (val - min) / range;
      return minFreq + fraction * freqRange;
    });
  }

  /**
   * Mengubah satu data titik frekuensi ke berkas WAV lokal dan memutarnya.
   */
  async _playSingleNote(frequency, duration) {
    try {
      const buffer = generateSineWaveWav(frequency, duration);
      const base64Data = uint8ToBase64(new Uint8Array(buffer));
      
      const fileUri = `${FileSystem.cacheDirectory}sonify_note.wav`;
      
      // Tulis file WAV biner ke penyimpanan lokal cache
      await FileSystem.writeAsStringAsync(fileUri, base64Data, {
        encoding: FileSystem.EncodingType.Base64,
      });

      // Putar nada
      if (this.soundInstance) {
        this.soundInstance.release();
        this.soundInstance = null;
      }

      const player = createAudioPlayer(fileUri);
      player.volume = 0.8;
      this.soundInstance = player;
      player.play();

      // Tunggu hingga durasi nada habis
      await new Promise(resolve => setTimeout(resolve, duration * 1000));
    } catch (error) {
      console.warn('Gagal memutar nada sonifikasi:', error);
    }
  }

  /**
   * Memulai proses sonifikasi grafik untuk deretan data numerik.
   * @param {Array<number>} dataPoints - Array nilai angka
   * @param {function} onNoteChange - callback menginformasikan index nada aktif (untuk animasi visual)
   */
  async sonifyChart(dataPoints, onNoteChange) {
    if (this.isSonifying || dataPoints.length === 0) return;
    this.isSonifying = true;

    try {
      // Hentikan sejenak player dokumen jika sedang berputar
      // (Biar suaranya tidak bertabrakan)
      // Kami buat pemutaran sonifikasi eksklusif
      const frequencies = this._mapValuesToFrequencies(dataPoints);
      const noteDuration = 0.35; // Nada 350 milidetik

      for (let i = 0; i < frequencies.length; i++) {
        if (!this.isSonifying) break; // Interrupted
        
        if (onNoteChange) onNoteChange(i);
        playSelectionHaptic(); // Getaran taktil tipis mengikuti nada grafik

        await this._playSingleNote(frequencies[i], noteDuration);
        
        // Jeda kecil antar nada
        await new Promise(resolve => setTimeout(resolve, 100));
      }
    } catch (error) {
      console.error('Sonifikasi terhenti:', error);
    } finally {
      this.isSonifying = false;
      if (onNoteChange) onNoteChange(-1);
      
      if (this.soundInstance) {
        this.soundInstance.release();
        this.soundInstance = null;
      }
    }
  }

  /**
   * Menghentikan sonifikasi yang sedang berjalan.
   */
  stop() {
    this.isSonifying = false;
  }
}

export default new SonificationService();
