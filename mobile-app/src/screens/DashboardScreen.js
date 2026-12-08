import React, { useState, useEffect, useCallback } from 'react';
import {
  View,
  Text,
  StyleSheet,
  FlatList,
  TouchableOpacity,
  ScrollView,
  RefreshControl,
  ActivityIndicator,
  SafeAreaView,
  StatusBar,
  AccessibilityInfo,
} from 'react-native';
import { Mic, RefreshCw, AudioLines, ChevronRight } from 'lucide-react-native';
import { fetchIndicators, fetchDocuments } from '../utils/api';
import { playSelectionHaptic, playNotificationHaptic } from '../utils/haptics';
import VoiceSearchModal from '../components/VoiceSearchModal';

export default function DashboardScreen({ navigation }) {
  const [indicators, setIndicators] = useState([]);
  const [documents, setDocuments] = useState([]);
  const [selectedIndicator, setSelectedIndicator] = useState(null);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [voiceModalVisible, setVoiceModalVisible] = useState(false);
  const [voiceFilterApplied, setVoiceFilterApplied] = useState(false);
  const [searchSummary, setSearchSummary] = useState('');

  // Muat data awal
  const loadData = useCallback(async (isRefresh = false) => {
    if (isRefresh) setRefreshing(true);
    else setLoading(true);

    try {
      const fetchedIndicators = await fetchIndicators();
      setIndicators(fetchedIndicators);

      const docParams = selectedIndicator ? { indicator_id: selectedIndicator.id } : {};
      const docResponse = await fetchDocuments(docParams);
      setDocuments(docResponse.data || []);
      setVoiceFilterApplied(false);
      setSearchSummary('');
    } catch (error) {
      console.error('Error memuat data dashboard:', error);
      playNotificationHaptic('error');
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [selectedIndicator]);

  useEffect(() => {
    loadData();
  }, [selectedIndicator]);

  // Handler saat kategori indikator dipilih
  const handleSelectIndicator = (indicator) => {
    playSelectionHaptic();
    if (selectedIndicator?.id === indicator.id) {
      setSelectedIndicator(null); // Deselect
      AccessibilityInfo.announceForAccessibility('Filter indikator dilepas. Menampilkan semua dokumen.');
    } else {
      setSelectedIndicator(indicator);
      AccessibilityInfo.announceForAccessibility(`Menyaring dokumen berdasarkan indikator ${indicator.name}.`);
    }
  };

  // Handler untuk hasil pencarian suara
  const handleVoiceSearchResults = (results, parsed) => {
    setDocuments(results);
    setVoiceFilterApplied(true);
    
    // Tampilkan rangkuman filter yang aktif
    let summary = 'Filter aktif: ';
    if (parsed.year) summary += `Tahun ${parsed.year}. `;
    if (parsed.type) summary += `Tipe ${parsed.type === 'brs' ? 'BRS' : 'Publikasi'}. `;
    if (parsed.search_text) summary += `Kata kunci: "${parsed.search_text}".`;
    setSearchSummary(summary || 'Hasil pencarian suara.');
  };

  // Render dokumen
  const renderDocumentItem = ({ item }) => {
    const playInfo = item.play_count > 0 ? `Diputar ${item.play_count} kali` : 'Belum pernah diputar';
    const a11yLabel = `Dokumen: ${item.title}. Tahun ${item.year}. Durasi ${item.audio_duration_formatted || '0 detik'}. ${playInfo}. Ketuk dua kali untuk membuka pemutar audio.`;

    return (
      <TouchableOpacity
        style={styles.card}
        onPress={() => {
          playSelectionHaptic();
          navigation.navigate('Detail', { uuid: item.uuid });
        }}
        accessibilityLabel={a11yLabel}
        accessibilityRole="button"
        accessibilityHint="Beralih ke layar pemutaran audio dokumen"
      >
        <View style={styles.cardHeader}>
          <Text style={styles.cardType}>{item.type === 'brs' ? 'BRS' : 'Publikasi'}</Text>
          <Text style={styles.cardYear}>{item.year}</Text>
        </View>

        <Text style={styles.cardTitle} numberOfLines={2}>
          {item.title}
        </Text>

        <View style={styles.cardFooter}>
          <View style={styles.audioDurationContainer}>
            <AudioLines size={16} color="#3B82F6" style={styles.durationIcon} />
            <Text style={styles.durationText}>{item.audio_duration_formatted || '0:00'}</Text>
          </View>
          <ChevronRight size={18} color="#94A3B8" />
        </View>
      </TouchableOpacity>
    );
  };

  return (
    <SafeAreaView style={styles.container}>
      <StatusBar barStyle="light-content" backgroundColor="#0F172A" />

      {/* Header */}
      <View style={styles.header}>
        <View>
          <Text style={styles.headerSubtitle}>BPS Sulawesi Utara</Text>
          <Text style={styles.headerTitle} accessibilityRole="header">
            Audio Statistik
          </Text>
        </View>
        <TouchableOpacity
          onPress={() => loadData(true)}
          accessibilityLabel="Segarkan data"
          accessibilityHint="Mengambil ulang data dokumen dan indikator dari server"
          style={styles.refreshButton}
        >
          <RefreshCw size={20} color="#F8FAFC" />
        </TouchableOpacity>
      </View>

      {/* Rangkuman filter suara */}
      {voiceFilterApplied && (
        <View style={styles.voiceSummaryContainer}>
          <Text style={styles.voiceSummaryText} accessibilityLiveRegion="polite">
            {searchSummary}
          </Text>
          <TouchableOpacity
            style={styles.clearFilterButton}
            onPress={() => loadData(false)}
            accessibilityLabel="Hapus pencarian suara"
          >
            <Text style={styles.clearFilterButtonText}>Reset</Text>
          </TouchableOpacity>
        </View>
      )}

      {/* Bagian Indikator (Horizontal Slider) */}
      <View style={styles.indicatorSection}>
        <Text style={styles.sectionTitle} accessibilityRole="header">
          Pilih Kategori Indikator
        </Text>
        <ScrollView
          horizontal
          showsHorizontalScrollIndicator={false}
          contentContainerStyle={styles.indicatorContainer}
        >
          {indicators.map((ind) => {
            const isSelected = selectedIndicator?.id === ind.id;
            const a11yLabel = `Kategori ${ind.name}. Berisi ${ind.active_documents_count || 0} dokumen. ${
              isSelected ? 'Sedang aktif.' : ''
            }`;

            return (
              <TouchableOpacity
                key={ind.id}
                style={[
                  styles.indicatorBadge,
                  isSelected && styles.indicatorBadgeSelected,
                ]}
                onPress={() => handleSelectIndicator(ind)}
                accessibilityLabel={a11yLabel}
                accessibilityRole="checkbox"
                accessibilityState={{ checked: isSelected }}
              >
                <Text
                  style={[
                    styles.indicatorText,
                    isSelected && styles.indicatorTextSelected,
                  ]}
                >
                  {ind.name}
                </Text>
                <View
                  style={[
                    styles.indicatorCount,
                    isSelected && styles.indicatorCountSelected,
                  ]}
                >
                  <Text style={styles.indicatorCountText}>{ind.active_documents_count || 0}</Text>
                </View>
              </TouchableOpacity>
            );
          })}
        </ScrollView>
      </View>

      {/* Bagian Dokumen (Vertical List) */}
      <View style={styles.documentSection}>
        <View style={styles.docHeaderContainer}>
          <Text style={styles.sectionTitle} accessibilityRole="header">
            Daftar Dokumen Audio
          </Text>
          {selectedIndicator && (
            <Text style={styles.filterNotice}>Filtered</Text>
          )}
        </View>

        {loading ? (
          <View style={styles.centered}>
            <ActivityIndicator size="large" color="#3B82F6" />
            <Text style={styles.loadingText}>Memuat dokumen...</Text>
          </View>
        ) : (
          <FlatList
            data={documents}
            renderItem={renderDocumentItem}
            keyExtractor={(item) => item.uuid}
            contentContainerStyle={styles.listContainer}
            refreshControl={
              <RefreshControl
                refreshing={refreshing}
                onRefresh={() => loadData(true)}
                tintColor="#3B82F6"
              />
            }
            ListEmptyComponent={
              <View style={styles.centered}>
                <Text style={styles.emptyText}>Tidak ada dokumen audio yang ditemukan.</Text>
              </View>
            }
          />
        )}
      </View>

      {/* Floating Action Button (FAB) Pencarian Suara */}
      <TouchableOpacity
        style={styles.fab}
        onPress={() => {
          playSelectionHaptic();
          setVoiceModalVisible(true);
        }}
        accessibilityLabel="Mulai pencarian suara"
        accessibilityHint="Ketuk untuk membuka modal pencarian suara berbasis teks dan audio"
        accessibilityRole="button"
      >
        <Mic size={28} color="#FFF" />
      </TouchableOpacity>

      {/* Modal Pencarian Suara */}
      <VoiceSearchModal
        visible={voiceModalVisible}
        onClose={() => setVoiceModalVisible(false)}
        onSearchResults={handleVoiceSearchResults}
      />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#0F172A', // Slate-900
  },
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingHorizontal: 20,
    paddingVertical: 16,
    borderBottomWidth: 1,
    borderBottomColor: '#1E293B',
  },
  headerSubtitle: {
    fontSize: 12,
    color: '#94A3B8',
    fontWeight: '600',
    textTransform: 'uppercase',
    letterSpacing: 1,
  },
  headerTitle: {
    fontSize: 24,
    fontWeight: 'bold',
    color: '#F8FAFC',
  },
  refreshButton: {
    width: 44,
    height: 44,
    borderRadius: 12,
    backgroundColor: '#1E293B',
    justifyContent: 'center',
    alignItems: 'center',
  },
  voiceSummaryContainer: {
    flexDirection: 'row',
    backgroundColor: '#1E1B4B', // Indigo-950
    padding: 12,
    marginHorizontal: 20,
    marginTop: 10,
    borderRadius: 8,
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  voiceSummaryText: {
    color: '#C7D2FE',
    fontSize: 14,
    flex: 1,
  },
  clearFilterButton: {
    paddingHorizontal: 12,
    paddingVertical: 6,
    backgroundColor: '#4338CA',
    borderRadius: 6,
  },
  clearFilterButtonText: {
    color: '#FFF',
    fontSize: 12,
    fontWeight: '600',
  },
  indicatorSection: {
    paddingVertical: 16,
  },
  sectionTitle: {
    fontSize: 16,
    fontWeight: 'bold',
    color: '#94A3B8',
    paddingHorizontal: 20,
    marginBottom: 10,
  },
  indicatorContainer: {
    paddingHorizontal: 15,
  },
  indicatorBadge: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#1E293B',
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 20,
    marginHorizontal: 5,
    borderWidth: 1,
    borderColor: '#334155',
  },
  indicatorBadgeSelected: {
    backgroundColor: '#3B82F6',
    borderColor: '#60A5FA',
  },
  indicatorText: {
    fontSize: 14,
    fontWeight: '600',
    color: '#CBD5E1',
    marginRight: 8,
  },
  indicatorTextSelected: {
    color: '#FFF',
  },
  indicatorCount: {
    backgroundColor: '#334155',
    paddingHorizontal: 8,
    paddingVertical: 2,
    borderRadius: 10,
  },
  indicatorCountSelected: {
    backgroundColor: '#1D4ED8',
  },
  indicatorCountText: {
    fontSize: 12,
    fontWeight: 'bold',
    color: '#FFF',
  },
  documentSection: {
    flex: 1,
  },
  docHeaderContainer: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingRight: 20,
  },
  filterNotice: {
    fontSize: 12,
    color: '#3B82F6',
    fontWeight: 'bold',
  },
  listContainer: {
    paddingHorizontal: 20,
    paddingBottom: 80,
  },
  card: {
    backgroundColor: '#1E293B',
    borderRadius: 16,
    padding: 16,
    marginBottom: 12,
    borderWidth: 1,
    borderColor: '#334155',
  },
  cardHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginBottom: 8,
  },
  cardType: {
    fontSize: 11,
    fontWeight: 'bold',
    color: '#3B82F6',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },
  cardYear: {
    fontSize: 12,
    color: '#94A3B8',
    fontWeight: '500',
  },
  cardTitle: {
    fontSize: 16,
    fontWeight: 'bold',
    color: '#F8FAFC',
    lineHeight: 22,
    marginBottom: 12,
  },
  cardFooter: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  audioDurationContainer: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  durationIcon: {
    marginRight: 6,
  },
  durationText: {
    fontSize: 13,
    color: '#94A3B8',
    fontWeight: '500',
  },
  fab: {
    position: 'absolute',
    bottom: 24,
    right: 24,
    width: 64,
    height: 64,
    borderRadius: 32,
    backgroundColor: '#3B82F6',
    justifyContent: 'center',
    alignItems: 'center',
    elevation: 8,
    shadowColor: '#3B82F6',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.4,
    shadowRadius: 8,
  },
  centered: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
    padding: 40,
  },
  loadingText: {
    color: '#94A3B8',
    marginTop: 10,
    fontSize: 14,
  },
  emptyText: {
    color: '#94A3B8',
    textAlign: 'center',
    fontSize: 15,
  },
});
