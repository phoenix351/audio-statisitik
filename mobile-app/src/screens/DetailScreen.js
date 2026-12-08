import React, { useState, useEffect, useRef } from 'react';
import {
  View,
  Text,
  StyleSheet,
  TouchableOpacity,
  ActivityIndicator,
  SafeAreaView,
  ScrollView,
  AccessibilityInfo,
  Linking,
  Platform,
  Modal,
} from 'react-native';
import {
  Play,
  Pause,
  RotateCcw,
  RotateCw,
  Gauge,
  Download,
  ArrowLeft,
  Calendar,
  FileText,
  Trash2,
  TrendingUp,
  Volume2,
} from 'lucide-react-native';
import {
  fetchDocumentDetail,
  incrementPlayCount,
  incrementDownloadCount,
} from '../utils/api';
import AudioService from '../services/AudioService';
import OfflineManager from '../services/OfflineManager';
import SonificationService from '../services/SonificationService';
import { playSelectionHaptic, playNotificationHaptic } from '../utils/haptics';

export default function DetailScreen({ route, navigation }) {
  const { uuid } = route.params;
  const [document, setDocument] = useState(null);
  const [loading, setLoading] = useState(true);
  const [isDownloaded, setIsDownloaded] = useState(false);
  const [downloadProgress, setDownloadProgress] = useState(0);
  const [isDownloading, setIsDownloading] = useState(false);
  const [activeSonifyIndex, setActiveSonifyIndex] = useState(-1);
  const [audioStatus, setAudioStatus] = useState({
    isPlaying: false,
    positionMillis: 0,
    durationMillis: 0,
    isLoading: false,
    rate: 1.0,
  });

  // State untuk mockup PDF Viewer
  const [pdfModalVisible, setPdfModalVisible] = useState(false);
  const [pdfPage, setPdfPage] = useState(1);
  const [pdfZoom, setPdfZoom] = useState(1.0);
  const [isReadingAloud, setIsReadingAloud] = useState(false);
  const [readProgress, setReadProgress] = useState(0);
  const readingTimerRef = useRef(null);

  // Ambil mock dataset grafik berdasarkan indikator dokumen
  const getChartData = (doc) => {
    const slug = doc.indicator?.slug || '';
    if (slug.includes('inflasi')) {
      return {
        label: 'Tingkat Inflasi Tahunan (%)',
        points: [2.3, 2.7, 3.1, 3.8, 3.4, 2.9],
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun'],
        color: '#EF4444', // Red-500
      };
    }
    if (slug.includes('miskin') || slug.includes('kemiskinan')) {
      return {
        label: 'Persentase Kemiskinan (%)',
        points: [8.5, 8.2, 7.9, 7.6, 7.3, 7.0],
        labels: ['2021', '2022', '23-S1', '23-S2', '24-S1', '24-S2'],
        color: '#EAB308', // Yellow-500
      };
    }
    if (slug.includes('gini') || slug.includes('pemerataan')) {
      return {
        label: 'Indeks Rasio Gini',
        points: [0.362, 0.358, 0.365, 0.359, 0.355],
        labels: ['2020', '2021', '2022', '2023', '2024'],
        color: '#10B981', // Emerald-500
      };
    }
    // Default
    return {
      label: 'Pertumbuhan Indikator',
      points: [4.2, 4.8, 5.2, 5.0, 5.4, 5.8],
      labels: ['T1', 'T2', 'T3', 'T4', 'T5', 'T6'],
      color: '#3B82F6', // Blue-500
    };
  };

  // Muat data detail dokumen
  useEffect(() => {
    async function loadDetail() {
      try {
        const doc = await fetchDocumentDetail(uuid);
        setDocument(doc);

        // Cek apakah file sudah terunduh offline
        const downloaded = await OfflineManager.isDownloaded(uuid);
        setIsDownloaded(downloaded);
        
        // Setup status listener pada AudioService
        AudioService.setStatusCallback((status) => {
          setAudioStatus(status);
        });

        // Set loading false langsung setelah metadata siap agar antarmuka instan muncul
        setLoading(false);

        // Tentukan URI sumber audio (Utamakan Local file jika terunduh)
        if (doc.mp3_url) {
          const sourceUri = downloaded
            ? OfflineManager.getLocalUri(uuid)
            : doc.mp3_url;

          // Pemuatan audio dilakukan secara async agar tidak memblokir render UI
          AudioService.loadAndPlay(sourceUri)
            .then(() => {
              incrementPlayCount(uuid).catch(err => 
                console.warn('Gagal mencatat play count:', err.message)
              );
            })
            .catch(err => {
              console.warn('Gagal memuat audio player di background:', err.message);
            });
        }
      } catch (error) {
        console.error('Gagal memuat detail dokumen:', error);
        playNotificationHaptic('error');
        setLoading(false);
      }
    }

    loadDetail();

    // Cleanup audio, sonifikasi, dan timer pembacaan ketika keluar
    return () => {
      AudioService.setStatusCallback(null);
      AudioService.unload();
      SonificationService.stop();
      if (readingTimerRef.current) {
        clearInterval(readingTimerRef.current);
      }
    };
  }, [uuid]);

  // Format durasi milidetik ke MM:SS
  const formatTime = (millis) => {
    if (isNaN(millis) || millis <= 0) return '00:00';
    const totalSeconds = Math.floor(millis / 1000);
    const seconds = totalSeconds % 60;
    const minutes = Math.floor(totalSeconds / 60);
    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
  };

  // Toggle putar/jeda
  const handlePlayPause = async () => {
    playSelectionHaptic();
    if (audioStatus.isPlaying) {
      await AudioService.pause();
      AccessibilityInfo.announceForAccessibility('Audio dijeda.');
    } else {
      await AudioService.play();
      AccessibilityInfo.announceForAccessibility('Audio diputar.');
    }
  };

  // Skip mundur 10 detik
  const handleSkipBackward = async () => {
    playSelectionHaptic();
    await AudioService.skipBackward(10);
    const currentText = formatTime(audioStatus.positionMillis - 10000);
    AccessibilityInfo.announceForAccessibility(`Mundur 10 detik. Posisi sekarang ${currentText}.`);
  };

  // Skip maju 10 detik
  const handleSkipForward = async () => {
    playSelectionHaptic();
    await AudioService.skipForward(10);
    const currentText = formatTime(audioStatus.positionMillis + 10000);
    AccessibilityInfo.announceForAccessibility(`Maju 10 detik. Posisi sekarang ${currentText}.`);
  };

  // Ubah kecepatan audio (1.0x -> 1.25x -> 1.5x -> 2.0x -> 1.0x)
  const handleToggleRate = async () => {
    playSelectionHaptic();
    const rates = [1.0, 1.25, 1.5, 2.0];
    const currentIndex = rates.indexOf(audioStatus.rate);
    const nextIndex = (currentIndex + 1) % rates.length;
    const nextRate = rates[nextIndex];
    
    await AudioService.setRate(nextRate);
    AccessibilityInfo.announceForAccessibility(`Kecepatan pemutaran diubah menjadi ${nextRate} kali.`);
  };

  // Unduh audio offline
  const handleDownloadToggle = async () => {
    playSelectionHaptic();

    if (isDownloaded) {
      // Hapus offline
      try {
        await OfflineManager.deleteAudio(uuid);
        setIsDownloaded(false);
        playNotificationHaptic('success');
        AccessibilityInfo.announceForAccessibility('Audio luring dihapus. Memutar via streaming internet.');
        
        // Muat ulang audio player ke online stream URL
        if (audioStatus.isPlaying) await AudioService.pause();
        await AudioService.loadAndPlay(document.mp3_url);
      } catch (err) {
        playNotificationHaptic('error');
      }
    } else {
      // Mulai download
      setIsDownloading(true);
      setDownloadProgress(0);
      AccessibilityInfo.announceForAccessibility('Memulai pengunduhan file audio.');
      
      try {
        await OfflineManager.downloadAudio(document, (progress) => {
          setDownloadProgress(progress);
        });
        setIsDownloaded(true);
        playNotificationHaptic('success');
        AccessibilityInfo.announceForAccessibility('Unduhan selesai. File audio sekarang tersimpan luring.');

        // Muat ulang audio player ke file lokal
        const localUri = OfflineManager.getLocalUri(uuid);
        if (audioStatus.isPlaying) await AudioService.pause();
        await AudioService.loadAndPlay(localUri);
      } catch (err) {
        playNotificationHaptic('error');
        AccessibilityInfo.announceForAccessibility('Gagal mengunduh audio.');
      } finally {
        setIsDownloading(false);
      }
    }
  };

  // Sonifikasi Grafik Statistik
  const handleSonifyChart = async () => {
    playSelectionHaptic();
    const chart = getChartData(document);

    // Hentikan pemutar audio utama terlebih dahulu agar tidak bertabrakan suara
    if (audioStatus.isPlaying) {
      await AudioService.pause();
    }

    AccessibilityInfo.announceForAccessibility(
      `Memulai sonifikasi grafik data: ${chart.label}. Mendengarkan tren angka dari kiri ke kanan.`
    );

    // Jalankan sonifikasi
    await SonificationService.sonifyChart(chart.points, (activeIndex) => {
      setActiveSonifyIndex(activeIndex);
    });

    AccessibilityInfo.announceForAccessibility('Sonifikasi grafik selesai.');
  };

  // Download/Buka file PDF Asli di luar
  const handleOpenOriginalPdf = async () => {
    if (!document || !document.file_url) return;
    playSelectionHaptic();
    
    try {
      await incrementDownloadCount(uuid);
      await Linking.openURL(document.file_url);
      playNotificationHaptic('success');
    } catch (err) {
      console.error('Gagal mengunduh PDF:', err);
      playNotificationHaptic('error');
    }
  };

  // Buka mockup pembaca PDF
  const handlePdfButtonPress = () => {
    playSelectionHaptic();
    setPdfPage(1);
    setPdfZoom(1.0);
    setIsReadingAloud(false);
    setReadProgress(0);
    if (readingTimerRef.current) clearInterval(readingTimerRef.current);
    setPdfModalVisible(true);
  };

  const totalPdfPages = 6;

  // Mengambil konten tiap halaman mockup PDF
  const getPdfPageContent = (doc, pageNum) => {
    const indicatorName = doc.indicator?.name || 'Statistik Utama';
    const year = doc.year || new Date().getFullYear();

    switch (pageNum) {
      case 1:
        return {
          title: "HALAMAN SAMPUL",
          isCover: true,
          content: null
        };
      case 2:
        return {
          title: "I. RINGKASAN EKSEKUTIF",
          content: `Laporan Resmi Badan Pusat Statistik Provinsi Sulawesi Utara Tahun ${year}.\n\n` +
            `Dokumen ini menyajikan data terkini mengenai perkembangan indikator ${indicatorName}. ` +
            `Berdasarkan data yang terkumpul, terlihat perkembangan yang dinamis dan berkesinambungan. ` +
            `Statistik ini dirancang untuk memberikan informasi yang objektif, akurat, dan tepercaya bagi para akademisi, ` +
            `pengambil kebijakan, dan seluruh lapisan masyarakat Sulawesi Utara.\n\n` +
            `Perubahan indikator ${indicatorName} dipengaruhi oleh berbagai faktor domestik dan regional, ` +
            `yang tercatat secara rinci dalam bab-bab laporan ini.`
        };
      case 3:
        return {
          title: "II. TABEL DATA HISTORIS",
          isTable: true,
          content: null
        };
      case 4:
        return {
          title: "III. GRAFIK PERKEMBANGAN",
          isChart: true,
          content: null
        };
      case 5:
        return {
          title: "IV. ANALISIS & REKOMENDASI",
          content: `Analisis perkembangan indikator ${indicatorName} Provinsi Sulawesi Utara:\n\n` +
            `1. Tren Pengeluaran: Kelompok pengeluaran masyarakat menunjukkan kestabilan konsumsi.\n` +
            `2. Stabilitas Harga: Kebijakan inflasi daerah berhasil meredam fluktuasi komoditas pangan pokok.\n` +
            `3. Pemerataan Ekonomi: Rasio gini perkotaan menunjukkan tren penurunan tipis, mengindikasikan program pemerataan berjalan kondusif.\n\n` +
            `Rekomendasi Kebijakan:\n` +
            `- Memperkuat ketahanan pasokan bahan makanan strategis.\n` +
            `- Optimalisasi padat karya untuk menekan angka kemiskinan di perdesaan.`
        };
      case 6:
        return {
          title: "V. METODOLOGI & KONTAK",
          content: `Metodologi Pengumpulan Data:\n` +
            `Data dihimpun melalui survei terstruktur bulanan dan triwulanan (Survei Angkatan Kerja Nasional, Survei Sosial Ekonomi Nasional) BPS RI.\n\n` +
            `Badan Pusat Statistik Provinsi Sulawesi Utara\n` +
            `Jl. 17 Agustus No. 4, Manado, Sulawesi Utara\n\n` +
            `Hubungi Kami:\n` +
            `- Telepon: (0431) 843100\n` +
            `- Email: bps7100@bps.go.id\n` +
            `- Website: sulut.bps.go.id`
        };
      default:
        return { title: "", content: "" };
    }
  };

  // Jalankan narasi suara untuk aksesibilitas tunanetra
  const handleReadAloudToggle = () => {
    playSelectionHaptic();
    if (isReadingAloud) {
      if (readingTimerRef.current) clearInterval(readingTimerRef.current);
      setIsReadingAloud(false);
      setReadProgress(0);
      AccessibilityInfo.announceForAccessibility('Narasi halaman dihentikan.');
    } else {
      setIsReadingAloud(true);
      setReadProgress(0);
      
      const pageInfo = getPdfPageContent(document, pdfPage);
      const chart = getChartData(document);
      let pageText = `Halaman ${pdfPage}. ${pageInfo.title}. `;
      if (pageInfo.isCover) {
        pageText += `Halaman Sampul. ${document.title}. Tahun ${document.year}. Penerbit Badan Pusat Statistik Provinsi Sulawesi Utara.`;
      } else if (pageInfo.isTable) {
        pageText += `Halaman Tabel Data Historis. ${chart.label}. `;
        chart.points.forEach((pt, idx) => {
          pageText += `Periode ${chart.labels[idx]} dengan nilai ${pt} persen. `;
        });
      } else if (pageInfo.isChart) {
        pageText += `Halaman Grafik Tren Perkembangan. Menampilkan diagram batang pertumbuhan statistik.`;
      } else {
        pageText += pageInfo.content;
      }
      
      AccessibilityInfo.announceForAccessibility(pageText);
      
      let currentProgress = 0;
      readingTimerRef.current = setInterval(() => {
        currentProgress += 2;
        if (currentProgress >= 100) {
          if (readingTimerRef.current) clearInterval(readingTimerRef.current);
          setIsReadingAloud(false);
          setReadProgress(0);
          AccessibilityInfo.announceForAccessibility('Selesai membacakan halaman.');
        } else {
          setReadProgress(currentProgress);
        }
      }, 300);
    }
  };

  // Menggambar konten visual halaman PDF
  const renderPdfPageContent = () => {
    const pageInfo = getPdfPageContent(document, pdfPage);
    const chart = getChartData(document);
    const indicatorColor = chart.color || '#3B82F6';

    if (pageInfo.isCover) {
      return (
        <View style={styles.pdfCoverContainer}>
          <View style={styles.pdfCoverBorder} />
          <Text style={styles.pdfCoverHeader}>LAPORAN RESMI STATISTIK</Text>
          <Text style={styles.pdfCoverSubHeader}>Provinsi Sulawesi Utara</Text>
          
          <View style={styles.pdfCoverLogoContainer}>
            <View style={[styles.pdfCoverLogoCircle, { borderColor: indicatorColor }]}>
              <FileText size={48} color={indicatorColor} />
            </View>
            <Text style={styles.pdfCoverLogoText}>BPS</Text>
          </View>

          <Text style={styles.pdfCoverTitle}>
            {document.title}
          </Text>
          
          <Text style={styles.pdfCoverYear}>
            Tahun {document.year}
          </Text>

          <Text style={styles.pdfCoverFooter}>
            BADAN PUSAT STATISTIK{"\n"}PROVINSI SULAWESI UTARA
          </Text>
        </View>
      );
    }

    if (pageInfo.isTable) {
      return (
        <View style={styles.pdfPageBody}>
          <Text style={styles.pdfPageTitle}>{pageInfo.title}</Text>
          <Text style={styles.pdfTableSub}>
            Tabel perkembangan indikator statistik secara berkala:
          </Text>
          
          <View style={styles.pdfTableHeader}>
            <Text style={[styles.pdfTableCell, styles.pdfTableCellHeader]}>Periode</Text>
            <Text style={[styles.pdfTableCell, styles.pdfTableCellHeader, { textAlign: 'right' }]}>Nilai</Text>
            <Text style={[styles.pdfTableCell, styles.pdfTableCellHeader, { textAlign: 'right' }]}>Perubahan</Text>
          </View>

          {chart.points.map((pt, idx) => {
            const diff = idx === 0 ? 0 : (pt - chart.points[idx - 1]);
            const diffText = idx === 0 ? '-' : (diff > 0 ? `+${diff.toFixed(2)}` : diff.toFixed(2));
            const diffColor = idx === 0 ? '#64748B' : (diff > 0 ? '#EF4444' : '#10B981');

            return (
              <View key={idx} style={[styles.pdfTableRow, idx % 2 === 1 && { backgroundColor: '#F8FAFC' }]}>
                <Text style={styles.pdfTableCell}>{chart.labels[idx]}</Text>
                <Text style={[styles.pdfTableCell, { textAlign: 'right', fontWeight: 'bold' }]}>{pt}%</Text>
                <Text style={[styles.pdfTableCell, { textAlign: 'right', color: diffColor }]}>{diffText}</Text>
              </View>
            );
          })}
          
          <Text style={styles.pdfSourceNotice}>
            Sumber: Badan Pusat Statistik Provinsi Sulawesi Utara
          </Text>
        </View>
      );
    }

    if (pageInfo.isChart) {
      return (
        <View style={styles.pdfPageBody}>
          <Text style={styles.pdfPageTitle}>{pageInfo.title}</Text>
          <Text style={styles.pdfTableSub}>
            Representasi visual tren perkembangan:
          </Text>

          <View style={styles.pdfVisualChartContainer}>
            {chart.points.map((pt, idx) => {
              const maxVal = Math.max(...chart.points);
              const heightPercent = maxVal > 0 ? (pt / maxVal) * 80 : 0;

              return (
                <View key={idx} style={styles.pdfChartColWrapper}>
                  <Text style={styles.pdfChartColValue}>{pt}</Text>
                  <View style={[styles.pdfChartCol, { height: `${heightPercent}%`, backgroundColor: indicatorColor }]} />
                  <Text style={styles.pdfChartColLabel}>{chart.labels[idx]}</Text>
                </View>
              );
            })}
          </View>
          
          <Text style={[styles.pdfChartDescription, { borderLeftColor: indicatorColor }]}>
            Grafik di atas memaparkan fluktuasi data {document.indicator?.name || 'indikator'} Sulawesi Utara. Visualisasi ini merepresentasikan tingkat kestabilan data historis.
          </Text>
        </View>
      );
    }

    return (
      <View style={styles.pdfPageBody}>
        <Text style={styles.pdfPageTitle}>{pageInfo.title}</Text>
        <Text style={styles.pdfPageContentText}>
          {pageInfo.content}
        </Text>
      </View>
    );
  };

  if (loading) {
    return (
      <View style={[styles.container, styles.centered]}>
        <ActivityIndicator size="large" color="#3B82F6" />
        <Text style={styles.loadingText}>Memuat detail dokumen...</Text>
      </View>
    );
  }

  if (!document) {
    return (
      <View style={[styles.container, styles.centered]}>
        <Text style={styles.errorText}>Dokumen tidak ditemukan.</Text>
      </View>
    );
  }

  const progressPercent = audioStatus.durationMillis > 0
    ? (audioStatus.positionMillis / audioStatus.durationMillis) * 100
    : 0;

  const chart = getChartData(document);

  return (
    <SafeAreaView style={styles.container}>
      {/* Header */}
      <View style={styles.header}>
        <TouchableOpacity
          onPress={() => navigation.goBack()}
          accessibilityLabel="Kembali ke dashboard"
          accessibilityHint="Mengarahkan kembali ke daftar dokumen utama"
          style={styles.backButton}
        >
          <ArrowLeft size={24} color="#FFF" />
        </TouchableOpacity>
        <Text style={styles.headerTitle} numberOfLines={1}>
          Detail Dokumen
        </Text>
      </View>

      <ScrollView contentContainerStyle={styles.scrollContainer}>
        {/* Metadata Card */}
        <View style={styles.metadataCard}>
          <View style={styles.docTypeRow}>
            <Text style={styles.docType}>
              {document.type === 'brs' ? 'BRS' : 'Publikasi'}
            </Text>
            {isDownloaded && (
              <View style={styles.offlineBadge}>
                <Text style={styles.offlineBadgeText}>LURING (OFFLINE)</Text>
              </View>
            )}
          </View>
          <Text style={styles.docTitle} accessibilityRole="header">
            {document.title}
          </Text>
          
          <View style={styles.metaRow}>
            <View style={styles.metaBadge}>
              <Calendar size={14} color="#94A3B8" style={styles.metaIcon} />
              <Text style={styles.metaText}>{document.year}</Text>
            </View>
            <View style={styles.metaBadge}>
              <FileText size={14} color="#94A3B8" style={styles.metaIcon} />
              <Text style={styles.metaText}>{document.file_size_formatted || '0 MB'}</Text>
            </View>
          </View>

          <Text style={styles.docDescription}>
            {document.description || 'Tidak ada deskripsi tambahan.'}
          </Text>
        </View>

        {/* Audio Player Controller */}
        <View style={styles.playerCard}>
          <View style={styles.downloadSection}>
            {isDownloading ? (
              <View style={styles.progressContainer}>
                <ActivityIndicator size="small" color="#3B82F6" />
                <Text style={styles.progressText}>
                  Mengunduh audio: {Math.round(downloadProgress * 100)}%
                </Text>
              </View>
            ) : (
              <TouchableOpacity
                style={[
                  styles.downloadAudioButton,
                  isDownloaded && styles.downloadAudioButtonActive,
                ]}
                onPress={handleDownloadToggle}
                accessibilityLabel={
                  isDownloaded ? 'Hapus audio luring' : 'Unduh audio luring'
                }
                accessibilityHint={
                  isDownloaded
                    ? 'Ketuk dua kali untuk menghapus file audio dari HP Anda'
                    : 'Ketuk dua kali untuk menyimpan audio luring agar bisa didengarkan tanpa kuota'
                }
              >
                {isDownloaded ? (
                  <>
                    <Trash2 size={16} color="#EF4444" style={{ marginRight: 6 }} />
                    <Text style={styles.downloadAudioTextActive}>Hapus File Luring</Text>
                  </>
                ) : (
                  <>
                    <Download size={16} color="#3B82F6" style={{ marginRight: 6 }} />
                    <Text style={styles.downloadAudioText}>Unduh Audio Offline</Text>
                  </>
                )}
              </TouchableOpacity>
            )}
          </View>

          {audioStatus.isLoading ? (
            <ActivityIndicator size="small" color="#3B82F6" style={{ marginBottom: 16 }} />
          ) : null}

          {/* Progress Seek Bar */}
          <View
            style={styles.seekBarContainer}
            accessible={true}
            accessibilityRole="adjustable"
            accessibilityLabel="Posisi putar audio"
            accessibilityValue={{
              text: `${formatTime(audioStatus.positionMillis)} dari ${formatTime(audioStatus.durationMillis)}`,
            }}
            accessibilityActions={[
              { name: 'increment', label: 'Maju 10 detik' },
              { name: 'decrement', label: 'Mundur 10 detik' },
            ]}
            onAccessibilityAction={(event) => {
              if (event.nativeEvent.actionName === 'increment') {
                handleSkipForward();
              } else if (event.nativeEvent.actionName === 'decrement') {
                handleSkipBackward();
              }
            }}
          >
            <View style={styles.seekBarTrack}>
              <View style={[styles.seekBarProgress, { width: `${progressPercent}%` }]} />
            </View>
            <View style={styles.timeRow}>
              <Text style={styles.timeText}>{formatTime(audioStatus.positionMillis)}</Text>
              <Text style={styles.timeText}>{formatTime(audioStatus.durationMillis)}</Text>
            </View>
          </View>

          {/* Control Buttons */}
          <View style={styles.controlsRow}>
            {/* Speed Rate Button */}
            <TouchableOpacity
              onPress={handleToggleRate}
              accessibilityLabel={`Kecepatan putar sekarang ${audioStatus.rate} kali.`}
              accessibilityHint="Ketuk dua kali untuk mempercepat suara"
              style={styles.rateButton}
            >
              <Gauge size={22} color="#3B82F6" />
              <Text style={styles.rateButtonText}>{audioStatus.rate}x</Text>
            </TouchableOpacity>

            {/* Skip Backward 10s */}
            <TouchableOpacity
              onPress={handleSkipBackward}
              accessibilityLabel="Mundur 10 detik"
              style={styles.circleButtonSmall}
            >
              <RotateCcw size={22} color="#FFF" />
            </TouchableOpacity>

            {/* Play / Pause Toggle */}
            <TouchableOpacity
              onPress={handlePlayPause}
              accessibilityLabel={audioStatus.isPlaying ? "Jeda audio" : "Putar audio"}
              accessibilityHint="Ketuk untuk menjeda atau memutar kembali audio dokumen statistik ini"
              style={styles.playButton}
            >
              {audioStatus.isPlaying ? (
                <Pause size={32} color="#FFF" />
              ) : (
                <Play size={32} color="#FFF" style={{ marginLeft: 4 }} />
              )}
            </TouchableOpacity>

            {/* Skip Forward 10s */}
            <TouchableOpacity
              onPress={handleSkipForward}
              accessibilityLabel="Maju 10 detik"
              style={styles.circleButtonSmall}
            >
              <RotateCw size={22} color="#FFF" />
            </TouchableOpacity>

            {/* Download PDF Button */}
            <TouchableOpacity
              onPress={handlePdfButtonPress}
              accessibilityLabel="Lihat dokumen PDF"
              accessibilityHint="Membuka pembaca dokumen PDF kustom di dalam aplikasi"
              style={styles.downloadButton}
            >
              <Download size={22} color="#3B82F6" />
              <Text style={styles.downloadButtonText}>PDF</Text>
            </TouchableOpacity>
          </View>
        </View>

        {/* Sonification & Chart Card */}
        <View style={styles.chartCard}>
          <View style={styles.chartHeader}>
            <TrendingUp size={20} color={chart.color} style={{ marginRight: 8 }} />
            <Text style={styles.chartTitle}>{chart.label}</Text>
          </View>

          {/* Kolom Visual Grafik */}
          <View style={styles.chartContainer}>
            {chart.points.map((pt, idx) => {
              // Menghitung tinggi relatif kolom grafik
              const maxVal = Math.max(...chart.points);
              const heightPercent = maxVal > 0 ? (pt / maxVal) * 100 : 0;
              const isActive = activeSonifyIndex === idx;

              return (
                <View key={idx} style={styles.colWrapper}>
                  <View style={styles.colTrack}>
                    <View
                      style={[
                        styles.colBar,
                        { height: `${heightPercent}%`, backgroundColor: chart.color },
                        isActive && styles.colBarActive,
                      ]}
                    />
                  </View>
                  <Text style={[styles.colLabel, isActive && styles.colLabelActive]}>
                    {pt}
                  </Text>
                  <Text style={styles.colLabelText}>{chart.labels[idx]}</Text>
                </View>
              );
            })}
          </View>

          {/* Tombol Sonifikasi Grafik (Sangat ramah aksesibilitas) */}
          <TouchableOpacity
            style={styles.sonifyButton}
            onPress={handleSonifyChart}
            accessibilityLabel={`Dengarkan tren grafik ${chart.label}`}
            accessibilityHint="Mengubah angka visual grafik ini menjadi suara nada tinggi-rendah berurutan dari kiri ke kanan."
          >
            <Volume2 size={20} color="#FFF" style={{ marginRight: 8 }} />
            <Text style={styles.sonifyButtonText}>Dengarkan Tren Grafik</Text>
          </TouchableOpacity>
        </View>
      </ScrollView>

      {/* Mockup Pembaca PDF Modal */}
      <Modal
        animationType="slide"
        transparent={true}
        visible={pdfModalVisible}
        onRequestClose={() => {
          if (readingTimerRef.current) clearInterval(readingTimerRef.current);
          setIsReadingAloud(false);
          setPdfModalVisible(false);
        }}
      >
        <SafeAreaView style={styles.pdfModalContainer}>
          {/* Header */}
          <View style={styles.pdfHeader}>
            <TouchableOpacity
              style={styles.pdfCloseButton}
              onPress={() => {
                if (readingTimerRef.current) clearInterval(readingTimerRef.current);
                setIsReadingAloud(false);
                setPdfModalVisible(false);
              }}
              accessibilityLabel="Tutup pembaca PDF"
            >
              <ArrowLeft size={24} color="#FFF" />
            </TouchableOpacity>
            <View style={styles.pdfHeaderTitleContainer}>
              <Text style={styles.pdfHeaderTitle} numberOfLines={1}>
                {document.file_name || 'dokumen.pdf'}
              </Text>
              <Text style={styles.pdfHeaderSubtitle}>
                Halaman {pdfPage} dari {totalPdfPages} (Zoom: {Math.round(pdfZoom * 100)}%)
              </Text>
            </View>
            <TouchableOpacity
              style={styles.pdfDownloadLinkButton}
              onPress={handleOpenOriginalPdf}
              accessibilityLabel="Buka file asli PDF"
              accessibilityHint="Membuka file PDF asli di peramban luar"
            >
              <Download size={22} color="#3B82F6" />
            </TouchableOpacity>
          </View>

          {/* PDF Page Viewport (White Paper sheet) */}
          <ScrollView
            contentContainerStyle={styles.pdfViewportContainer}
            maximumZoomScale={2.5}
            minimumZoomScale={0.8}
            showsVerticalScrollIndicator={true}
          >
            <View 
              style={[
                styles.pdfPaperSheet, 
                { transform: [{ scale: pdfZoom }] }
              ]}
            >
              {renderPdfPageContent()}
            </View>
          </ScrollView>

          {/* Read Aloud Narration Overlay (If active) */}
          {isReadingAloud && (
            <View style={styles.narrationOverlay}>
              <View style={styles.narrationRow}>
                <Volume2 size={16} color="#60A5FA" style={{ marginRight: 8 }} />
                <Text style={styles.narrationText}>
                  Asisten Aksesibilitas sedang membacakan halaman {pdfPage}...
                </Text>
              </View>
              <View style={styles.narrationTrack}>
                <View style={[styles.narrationProgress, { width: `${readProgress}%` }]} />
              </View>
            </View>
          )}

          {/* Footer toolbar */}
          <View style={styles.pdfFooter}>
            {/* Zoom controls */}
            <View style={styles.pdfZoomRow}>
              <TouchableOpacity
                onPress={() => setPdfZoom(prev => Math.max(0.8, prev - 0.2))}
                style={styles.pdfZoomButton}
                accessibilityLabel="Perkecil tampilan"
              >
                <Text style={styles.pdfZoomButtonText}>-</Text>
              </TouchableOpacity>
              <Text style={styles.pdfZoomLabel}>Zoom</Text>
              <TouchableOpacity
                onPress={() => setPdfZoom(prev => Math.min(2.0, prev + 0.2))}
                style={styles.pdfZoomButton}
                accessibilityLabel="Perbesar tampilan"
              >
                <Text style={styles.pdfZoomButtonText}>+</Text>
              </TouchableOpacity>
            </View>

            {/* Accessibility Narration */}
            <TouchableOpacity
              style={[styles.pdfReadAloudButton, isReadingAloud && styles.pdfReadAloudActive]}
              onPress={handleReadAloudToggle}
              accessibilityLabel={isReadingAloud ? "Hentikan pembacaan suara" : "Bacakan teks halaman ini"}
            >
              <Volume2 size={20} color="#FFF" style={{ marginRight: 8 }} />
              <Text style={styles.pdfReadAloudButtonText}>
                {isReadingAloud ? "Hentikan Narasi" : "Bacakan Halaman"}
              </Text>
            </TouchableOpacity>

            {/* Navigation controls */}
            <View style={styles.pdfNavRow}>
              <TouchableOpacity
                onPress={() => {
                  if (pdfPage > 1) {
                    setPdfPage(prev => prev - 1);
                    setReadProgress(0);
                    setIsReadingAloud(false);
                    if (readingTimerRef.current) clearInterval(readingTimerRef.current);
                  }
                }}
                disabled={pdfPage === 1}
                style={[styles.pdfNavButton, pdfPage === 1 && styles.pdfNavButtonDisabled]}
                accessibilityLabel="Halaman sebelumnya"
              >
                <Text style={styles.pdfNavButtonText}>Prev</Text>
              </TouchableOpacity>
              
              <Text style={styles.pdfPageText}>
                {pdfPage} / {totalPdfPages}
              </Text>
              
              <TouchableOpacity
                onPress={() => {
                  if (pdfPage < totalPdfPages) {
                    setPdfPage(prev => prev + 1);
                    setReadProgress(0);
                    setIsReadingAloud(false);
                    if (readingTimerRef.current) clearInterval(readingTimerRef.current);
                  }
                }}
                disabled={pdfPage === totalPdfPages}
                style={[styles.pdfNavButton, pdfPage === totalPdfPages && styles.pdfNavButtonDisabled]}
                accessibilityLabel="Halaman berikutnya"
              >
                <Text style={styles.pdfNavButtonText}>Next</Text>
              </TouchableOpacity>
            </View>
          </View>
        </SafeAreaView>
      </Modal>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#0F172A',
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 16,
    paddingVertical: 16,
    borderBottomWidth: 1,
    borderBottomColor: '#1E293B',
  },
  backButton: {
    padding: 8,
    borderRadius: 20,
    backgroundColor: '#1E293B',
    marginRight: 16,
  },
  headerTitle: {
    fontSize: 18,
    fontWeight: 'bold',
    color: '#F8FAFC',
    flex: 1,
  },
  scrollContainer: {
    padding: 20,
    paddingBottom: 40,
  },
  metadataCard: {
    backgroundColor: '#1E293B',
    borderRadius: 20,
    padding: 20,
    borderWidth: 1,
    borderColor: '#334155',
    marginBottom: 20,
  },
  docTypeRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 8,
  },
  docType: {
    fontSize: 12,
    fontWeight: 'bold',
    color: '#3B82F6',
    textTransform: 'uppercase',
    letterSpacing: 1,
  },
  offlineBadge: {
    backgroundColor: '#0284C7',
    paddingHorizontal: 8,
    paddingVertical: 3,
    borderRadius: 6,
  },
  offlineBadgeText: {
    fontSize: 10,
    fontWeight: 'bold',
    color: '#FFF',
  },
  docTitle: {
    fontSize: 22,
    fontWeight: 'bold',
    color: '#F8FAFC',
    lineHeight: 30,
    marginBottom: 12,
  },
  metaRow: {
    flexDirection: 'row',
    marginBottom: 20,
  },
  metaBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#0F172A',
    paddingHorizontal: 12,
    paddingVertical: 6,
    borderRadius: 8,
    marginRight: 10,
    borderWidth: 1,
    borderColor: '#1E293B',
  },
  metaIcon: {
    marginRight: 6,
  },
  metaText: {
    color: '#94A3B8',
    fontSize: 12,
    fontWeight: '600',
  },
  docDescription: {
    color: '#CBD5E1',
    fontSize: 15,
    lineHeight: 24,
  },
  playerCard: {
    backgroundColor: '#1E293B',
    borderRadius: 24,
    padding: 24,
    borderWidth: 1,
    borderColor: '#334155',
    alignItems: 'center',
    marginBottom: 20,
  },
  downloadSection: {
    width: '100%',
    alignItems: 'center',
    marginBottom: 20,
  },
  downloadAudioButton: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#0F172A',
    paddingHorizontal: 16,
    paddingVertical: 8,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: '#334155',
  },
  downloadAudioButtonActive: {
    backgroundColor: '#180B0B',
    borderColor: '#7F1D1D',
  },
  downloadAudioText: {
    fontSize: 13,
    color: '#3B82F6',
    fontWeight: 'bold',
  },
  downloadAudioTextActive: {
    fontSize: 13,
    color: '#EF4444',
    fontWeight: 'bold',
  },
  progressContainer: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  progressText: {
    color: '#3B82F6',
    fontSize: 13,
    fontWeight: 'bold',
    marginLeft: 8,
  },
  seekBarContainer: {
    width: '100%',
    marginBottom: 24,
  },
  seekBarTrack: {
    height: 8,
    borderRadius: 4,
    backgroundColor: '#334155',
    overflow: 'hidden',
    marginBottom: 8,
  },
  seekBarProgress: {
    height: '100%',
    backgroundColor: '#3B82F6',
  },
  timeRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
  },
  timeText: {
    color: '#94A3B8',
    fontSize: 12,
    fontWeight: '600',
  },
  controlsRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-around',
    width: '100%',
  },
  circleButtonSmall: {
    width: 48,
    height: 48,
    borderRadius: 24,
    backgroundColor: '#334155',
    justifyContent: 'center',
    alignItems: 'center',
  },
  playButton: {
    width: 80,
    height: 80,
    borderRadius: 40,
    backgroundColor: '#3B82F6',
    justifyContent: 'center',
    alignItems: 'center',
    elevation: 8,
    shadowColor: '#3B82F6',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.4,
    shadowRadius: 8,
  },
  rateButton: {
    alignItems: 'center',
    justifyContent: 'center',
    padding: 8,
    minWidth: 50,
  },
  rateButtonText: {
    color: '#3B82F6',
    fontSize: 12,
    fontWeight: 'bold',
    marginTop: 4,
  },
  downloadButton: {
    alignItems: 'center',
    justifyContent: 'center',
    padding: 8,
    minWidth: 50,
  },
  downloadButtonText: {
    color: '#3B82F6',
    fontSize: 12,
    fontWeight: 'bold',
    marginTop: 4,
  },
  chartCard: {
    backgroundColor: '#1E293B',
    borderRadius: 24,
    padding: 20,
    borderWidth: 1,
    borderColor: '#334155',
  },
  chartHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 20,
  },
  chartTitle: {
    fontSize: 15,
    fontWeight: 'bold',
    color: '#CBD5E1',
  },
  chartContainer: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    height: 140,
    alignItems: 'flex-end',
    paddingBottom: 10,
    borderBottomWidth: 1,
    borderBottomColor: '#334155',
    marginBottom: 16,
  },
  colWrapper: {
    flex: 1,
    alignItems: 'center',
    marginHorizontal: 4,
  },
  colTrack: {
    height: 90,
    width: 14,
    backgroundColor: '#0F172A',
    borderRadius: 7,
    justifyContent: 'flex-end',
    overflow: 'hidden',
  },
  colBar: {
    width: '100%',
    borderRadius: 7,
  },
  colBarActive: {
    backgroundColor: '#FFF',
    borderWidth: 1.5,
    borderColor: '#3B82F6',
    shadowColor: '#3B82F6',
    shadowOffset: { width: 0, height: 0 },
    shadowOpacity: 0.8,
    shadowRadius: 8,
    elevation: 4,
  },
  colLabel: {
    fontSize: 12,
    fontWeight: 'bold',
    color: '#CBD5E1',
    marginTop: 6,
  },
  colLabelActive: {
    color: '#FFF',
    scaleX: 1.2,
    scaleY: 1.2,
  },
  colLabelText: {
    fontSize: 9,
    color: '#64748B',
    marginTop: 2,
  },
  sonifyButton: {
    flexDirection: 'row',
    backgroundColor: '#3B82F6',
    borderRadius: 14,
    height: 52,
    alignItems: 'center',
    justifyContent: 'center',
    elevation: 4,
    shadowColor: '#3B82F6',
    shadowOffset: { width: 0, height: 2 },
    shadowOpacity: 0.2,
    shadowRadius: 4,
  },
  sonifyButtonText: {
    color: '#FFF',
    fontSize: 15,
    fontWeight: 'bold',
  },
  centered: {
    justifyContent: 'center',
    alignItems: 'center',
  },
  loadingText: {
    color: '#94A3B8',
    marginTop: 10,
    fontSize: 14,
  },
  errorText: {
    color: '#EF4444',
    fontSize: 16,
    fontWeight: 'bold',
  },
  pdfModalContainer: {
    flex: 1,
    backgroundColor: '#0F172A',
  },
  pdfHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 16,
    paddingVertical: 12,
    borderBottomWidth: 1,
    borderBottomColor: '#1E293B',
    backgroundColor: '#0F172A',
  },
  pdfCloseButton: {
    padding: 8,
    borderRadius: 20,
    backgroundColor: '#1E293B',
    marginRight: 16,
  },
  pdfHeaderTitleContainer: {
    flex: 1,
  },
  pdfHeaderTitle: {
    fontSize: 15,
    fontWeight: 'bold',
    color: '#F8FAFC',
  },
  pdfHeaderSubtitle: {
    fontSize: 12,
    color: '#94A3B8',
    marginTop: 2,
  },
  pdfDownloadLinkButton: {
    padding: 8,
    borderRadius: 20,
    backgroundColor: '#1E293B',
    marginLeft: 16,
  },
  pdfViewportContainer: {
    flexGrow: 1,
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 30,
    backgroundColor: '#1E293B',
  },
  pdfPaperSheet: {
    width: 320,
    minHeight: 450,
    backgroundColor: '#FFF',
    borderRadius: 8,
    padding: 24,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.3,
    shadowRadius: 10,
    elevation: 8,
  },
  pdfCoverContainer: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'space-between',
    minHeight: 400,
    borderWidth: 2,
    borderColor: '#E2E8F0',
    borderRadius: 4,
    padding: 20,
  },
  pdfCoverBorder: {
    position: 'absolute',
    top: 5,
    bottom: 5,
    left: 5,
    right: 5,
    borderWidth: 1,
    borderColor: '#CBD5E1',
    borderStyle: 'dashed',
  },
  pdfCoverHeader: {
    fontSize: 13,
    fontWeight: 'bold',
    color: '#475569',
    letterSpacing: 2,
    marginTop: 10,
  },
  pdfCoverSubHeader: {
    fontSize: 10,
    color: '#64748B',
    letterSpacing: 1,
  },
  pdfCoverLogoContainer: {
    alignItems: 'center',
    marginVertical: 20,
  },
  pdfCoverLogoCircle: {
    width: 80,
    height: 80,
    borderRadius: 40,
    borderWidth: 3,
    justifyContent: 'center',
    alignItems: 'center',
    marginBottom: 8,
  },
  pdfCoverLogoText: {
    fontSize: 14,
    fontWeight: '900',
    color: '#1E293B',
    letterSpacing: 1.5,
  },
  pdfCoverTitle: {
    fontSize: 15,
    fontWeight: 'bold',
    color: '#0F172A',
    textAlign: 'center',
    lineHeight: 22,
    marginHorizontal: 10,
  },
  pdfCoverYear: {
    fontSize: 12,
    fontWeight: '600',
    color: '#475569',
    marginVertical: 10,
  },
  pdfCoverFooter: {
    fontSize: 9,
    fontWeight: 'bold',
    color: '#64748B',
    textAlign: 'center',
    lineHeight: 14,
    marginBottom: 10,
  },
  pdfPageBody: {
    flex: 1,
  },
  pdfPageTitle: {
    fontSize: 14,
    fontWeight: 'bold',
    color: '#0F172A',
    borderBottomWidth: 2,
    borderBottomColor: '#E2E8F0',
    paddingBottom: 8,
    marginBottom: 16,
    letterSpacing: 0.5,
  },
  pdfTableSub: {
    fontSize: 10,
    color: '#64748B',
    marginBottom: 12,
    fontStyle: 'italic',
  },
  pdfTableHeader: {
    flexDirection: 'row',
    borderBottomWidth: 1.5,
    borderBottomColor: '#94A3B8',
    paddingBottom: 6,
    marginBottom: 6,
  },
  pdfTableCellHeader: {
    fontWeight: 'bold',
    color: '#334155',
  },
  pdfTableCell: {
    flex: 1,
    fontSize: 10,
    color: '#475569',
  },
  pdfTableRow: {
    flexDirection: 'row',
    paddingVertical: 8,
    borderBottomWidth: 1,
    borderBottomColor: '#F1F5F9',
    alignItems: 'center',
  },
  pdfSourceNotice: {
    fontSize: 8,
    color: '#94A3B8',
    marginTop: 16,
    fontStyle: 'italic',
  },
  pdfVisualChartContainer: {
    flexDirection: 'row',
    justifyContent: 'space-around',
    height: 180,
    alignItems: 'flex-end',
    marginVertical: 20,
    borderBottomWidth: 1,
    borderBottomColor: '#CBD5E1',
    paddingBottom: 10,
  },
  pdfChartColWrapper: {
    alignItems: 'center',
    flex: 1,
  },
  pdfChartColValue: {
    fontSize: 8,
    fontWeight: 'bold',
    color: '#334155',
    marginBottom: 4,
  },
  pdfChartCol: {
    width: 24,
    borderRadius: 3,
  },
  pdfChartColLabel: {
    fontSize: 8,
    color: '#64748B',
    marginTop: 6,
  },
  pdfChartDescription: {
    fontSize: 10,
    lineHeight: 15,
    color: '#475569',
    paddingLeft: 8,
    borderLeftWidth: 3,
    marginTop: 10,
    fontStyle: 'italic',
  },
  pdfPageContentText: {
    fontSize: 11,
    lineHeight: 18,
    color: '#334155',
  },
  pdfFooter: {
    paddingHorizontal: 16,
    paddingVertical: 16,
    borderTopWidth: 1,
    borderTopColor: '#1E293B',
    backgroundColor: '#0F172A',
    alignItems: 'center',
    width: '100%',
  },
  pdfZoomRow: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 12,
  },
  pdfZoomButton: {
    width: 32,
    height: 32,
    borderRadius: 16,
    backgroundColor: '#1E293B',
    justifyContent: 'center',
    alignItems: 'center',
    marginHorizontal: 12,
  },
  pdfZoomButtonText: {
    color: '#F8FAFC',
    fontSize: 16,
    fontWeight: 'bold',
  },
  pdfZoomLabel: {
    color: '#94A3B8',
    fontSize: 12,
    fontWeight: 'bold',
  },
  pdfReadAloudButton: {
    flexDirection: 'row',
    backgroundColor: '#10B981',
    borderRadius: 12,
    height: 44,
    paddingHorizontal: 20,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 16,
    width: '100%',
  },
  pdfReadAloudActive: {
    backgroundColor: '#EF4444',
  },
  pdfReadAloudButtonText: {
    color: '#FFF',
    fontSize: 14,
    fontWeight: 'bold',
  },
  pdfNavRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    width: '100%',
  },
  pdfNavButton: {
    backgroundColor: '#3B82F6',
    paddingHorizontal: 20,
    paddingVertical: 10,
    borderRadius: 8,
  },
  pdfNavButtonDisabled: {
    backgroundColor: '#1E293B',
    opacity: 0.5,
  },
  pdfNavButtonText: {
    color: '#FFF',
    fontWeight: 'bold',
    fontSize: 13,
  },
  pdfPageText: {
    color: '#F8FAFC',
    fontSize: 14,
    fontWeight: 'bold',
  },
  narrationOverlay: {
    backgroundColor: '#1E1B4B',
    padding: 12,
    borderTopWidth: 1,
    borderTopColor: '#312E81',
    width: '100%',
  },
  narrationRow: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 6,
  },
  narrationText: {
    color: '#C7D2FE',
    fontSize: 12,
    fontWeight: '500',
  },
  narrationTrack: {
    height: 4,
    backgroundColor: '#312E81',
    borderRadius: 2,
    overflow: 'hidden',
  },
  narrationProgress: {
    height: '100%',
    backgroundColor: '#60A5FA',
  },
});
