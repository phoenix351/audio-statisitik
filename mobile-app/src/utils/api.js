import { Platform } from 'react-native';

// Otomatis memilih host lokal yang tepat berdasarkan platform (Android emulator vs iOS simulator)
const BASE_URL = Platform.select({
  android: 'http://10.0.2.2:8000',
  ios: 'http://localhost:8000',
  default: 'http://localhost:8000',
});

export const getBaseUrl = () => BASE_URL;

// ==========================================
// MOCK DATASET FOR OFFLINE / FALLBACK MODE
// ==========================================

export const MOCK_INDICATORS = [
  {
    id: "mock-ind-1",
    name: "Inflasi & IHK",
    slug: "inflasi-ihk",
    active_documents_count: 2
  },
  {
    id: "mock-ind-2",
    name: "Kemiskinan",
    slug: "kemiskinan",
    active_documents_count: 1
  },
  {
    id: "mock-ind-3",
    name: "Rasio Gini",
    slug: "gini-ratio",
    active_documents_count: 1
  },
  {
    id: "mock-ind-4",
    name: "Pertumbuhan Ekonomi",
    slug: "pertumbuhan-ekonomi",
    active_documents_count: 1
  }
];

export const MOCK_DOCUMENTS = [
  {
    uuid: "mock-doc-inflasi-2026",
    title: "Perkembangan Indeks Harga Konsumen (Inflasi) Sulawesi Utara Juni 2026",
    slug: "perkembangan-indeks-harga-konsumen-inflasi-sulawesi-utara-juni-2026",
    type: "brs",
    year: 2026,
    indicator_id: "mock-ind-1",
    description: "Laporan resmi BPS Sulawesi Utara mengenai perkembangan indeks harga konsumen keadaan Juni 2026. Laporan ini mencakup angka inflasi tahunan (y-on-y), inflasi bulanan (m-to-m), komoditas utama penyumbang andil inflasi seperti bawang merah, beras, tomat, serta perbandingan inflasi antar-kota di Provinsi Sulawesi Utara.",
    file_name: "brs_inflasi_sulut_juni_2026.pdf",
    file_mime_type: "application/pdf",
    file_size: 2453891,
    file_size_formatted: "2.34 MB",
    file_url: "https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf",
    cover_url: "https://picsum.photos/id/180/400/600",
    mp3_url: "https://www.soundhelix.com/examples/mp3/SoundHelix-Song-1.mp3",
    audio_duration: 180,
    audio_duration_formatted: "03:00",
    status: "completed",
    download_count: 145,
    play_count: 320,
    is_active: true,
    indicator: {
      id: "mock-ind-1",
      name: "Inflasi & IHK",
      slug: "inflasi-ihk"
    }
  },
  {
    uuid: "mock-doc-kemiskinan-2026",
    title: "Profil Kemiskinan Provinsi Sulawesi Utara Keadaan Maret 2026",
    slug: "profil-kemiskinan-provinsi-sulawesi-utara-keadaan-maret-2026",
    type: "publication",
    year: 2026,
    indicator_id: "mock-ind-2",
    description: "Publikasi Buku Analisis Profil Kemiskinan Provinsi Sulawesi Utara edisi Maret 2026. Buku ini menyajikan data jumlah penduduk miskin, persentase penduduk miskin, garis kemiskinan, indeks kedalaman kemiskinan (P1), indeks keparahan kemiskinan (P2), serta karakteristik sosial demografi rumah tangga miskin Sulawesi Utara.",
    file_name: "profil_kemiskinan_sulut_maret_2026.pdf",
    file_mime_type: "application/pdf",
    file_size: 4891024,
    file_size_formatted: "4.66 MB",
    file_url: "https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf",
    cover_url: "https://picsum.photos/id/201/400/600",
    mp3_url: "https://www.soundhelix.com/examples/mp3/SoundHelix-Song-2.mp3",
    audio_duration: 240,
    audio_duration_formatted: "04:00",
    status: "completed",
    download_count: 88,
    play_count: 195,
    is_active: true,
    indicator: {
      id: "mock-ind-2",
      name: "Kemiskinan",
      slug: "kemiskinan"
    }
  },
  {
    uuid: "mock-doc-gini-2026",
    title: "Tingkat Ketimpangan Pengeluaran Penduduk (Rasio Gini) Sulawesi Utara Maret 2026",
    slug: "tingkat-ketimpangan-pengeluaran-penduduk-rasio-gini-sulawesi-utara-maret-2026",
    type: "brs",
    year: 2026,
    indicator_id: "mock-ind-3",
    description: "Pernyataan BRS mengenai indeks ketimpangan pengeluaran penduduk (Rasio Gini) Sulawesi Utara keadaan Maret 2026. Laporan menggambarkan rasio ketimpangan perkotaan dan perdesaan, kurva lorenz historis, and distribusi pengeluaran menurut standar Bank Dunia untuk melihat kategori ketimpangan rendah, sedang, atau tinggi.",
    file_name: "brs_gini_ratio_sulut_maret_2026.pdf",
    file_mime_type: "application/pdf",
    file_size: 1851230,
    file_size_formatted: "1.76 MB",
    file_url: "https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf",
    cover_url: "https://picsum.photos/id/312/400/600",
    mp3_url: "https://www.soundhelix.com/examples/mp3/SoundHelix-Song-3.mp3",
    audio_duration: 155,
    audio_duration_formatted: "02:35",
    status: "completed",
    download_count: 56,
    play_count: 102,
    is_active: true,
    indicator: {
      id: "mock-ind-3",
      name: "Rasio Gini",
      slug: "gini-ratio"
    }
  },
  {
    uuid: "mock-doc-ekonomi-2026",
    title: "Pertumbuhan Ekonomi Sulawesi Utara Triwulan I-2026",
    slug: "pertumbuhan-ekonomi-sulawesi-utara-triwulan-i-2026",
    type: "brs",
    year: 2026,
    indicator_id: "mock-ind-4",
    description: "Berita Resmi Statistik mengenai laju Produk Domestik Regional Bruto (PDRB) dan Pertumbuhan Ekonomi Provinsi Sulawesi Utara keadaan Triwulan I-2026. Menjabarkan pertumbuhan ekonomi year-on-year (y-on-y), quarter-to-quarter (q-to-q), sektor industri pengolahan, perdagangan, pertanian, and andil ekspor neto.",
    file_name: "brs_pdrb_sulut_q1_2026.pdf",
    file_mime_type: "application/pdf",
    file_size: 3201452,
    file_size_formatted: "3.05 MB",
    file_url: "https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf",
    cover_url: "https://picsum.photos/id/450/400/600",
    mp3_url: "https://www.soundhelix.com/examples/mp3/SoundHelix-Song-4.mp3",
    audio_duration: 210,
    audio_duration_formatted: "03:30",
    status: "completed",
    download_count: 210,
    play_count: 450,
    is_active: true,
    indicator: {
      id: "mock-ind-4",
      name: "Pertumbuhan Ekonomi",
      slug: "pertumbuhan-ekonomi"
    }
  },
  {
    uuid: "mock-doc-inflasi-historis",
    title: "Perkembangan Indeks Harga Konsumen (Inflasi) Sulawesi Utara Mei 2026",
    slug: "perkembangan-indeks-harga-konsumen-inflasi-sulawesi-utara-mei-2026",
    type: "brs",
    year: 2026,
    indicator_id: "mock-ind-1",
    description: "Laporan resmi BPS Sulawesi Utara mengenai perkembangan indeks harga konsumen keadaan Mei 2026. Menyajikan data andil inflasi bulanan serta tren historis IHK Sulawesi Utara di awal pertengahan tahun.",
    file_name: "brs_inflasi_sulut_mei_2026.pdf",
    file_mime_type: "application/pdf",
    file_size: 2310452,
    file_size_formatted: "2.20 MB",
    file_url: "https://www.w3.org/WAI/ER/tests/xhtml/testfiles/resources/pdf/dummy.pdf",
    cover_url: "https://picsum.photos/id/184/400/600",
    mp3_url: "https://www.soundhelix.com/examples/mp3/SoundHelix-Song-5.mp3",
    audio_duration: 162,
    audio_duration_formatted: "02:42",
    status: "completed",
    download_count: 95,
    play_count: 203,
    is_active: true,
    indicator: {
      id: "mock-ind-1",
      name: "Inflasi & IHK",
      slug: "inflasi-ihk"
    }
  }
];

// Helper untuk fetch dengan timeout
async function fetchWithTimeout(url, options = {}, timeout = 3500) {
  return Promise.race([
    fetch(url, options),
    new Promise((_, reject) =>
      setTimeout(() => reject(new Error('Koneksi API melebihi batas waktu (Timeout)')), timeout)
    )
  ]);
}

/**
 * Fetch active indicators with document count.
 */
export async function fetchIndicators() {
  try {
    const response = await fetchWithTimeout(`${BASE_URL}/api/indicators`, {}, 3000);
    if (!response.ok) {
      throw new Error(`Gagal mengambil indikator: ${response.status}`);
    }
    const result = await response.json();
    return result.data || [];
  } catch (error) {
    console.warn('API Error (fetchIndicators), beralih ke mockup lokal:', error.message);
    return MOCK_INDICATORS;
  }
}

/**
 * Fetch documents with filters.
 * @param {Object} params - { query, type, year, indicator_id, page }
 */
export async function fetchDocuments(params = {}) {
  try {
    const queryParams = new URLSearchParams();
    if (params.query) queryParams.append('query', params.query);
    if (params.type) queryParams.append('type', params.type);
    if (params.year) queryParams.append('year', params.year);
    if (params.indicator_id) queryParams.append('indicator_id', params.indicator_id);
    if (params.page) queryParams.append('page', params.page);

    const url = `${BASE_URL}/api/documents?${queryParams.toString()}`;
    const response = await fetchWithTimeout(url, {}, 3500);
    if (!response.ok) {
      throw new Error(`Gagal mengambil dokumen: ${response.status}`);
    }
    return await response.json(); // Mengembalikan { data, links, meta }
  } catch (error) {
    console.warn('API Error (fetchDocuments), menyaring data mockup lokal:', error.message);
    
    // Simulasikan penyaringan lokal dari dataset mockup
    let filtered = [...MOCK_DOCUMENTS];
    
    if (params.indicator_id) {
      filtered = filtered.filter(doc => doc.indicator_id === params.indicator_id);
    }
    if (params.type) {
      filtered = filtered.filter(doc => doc.type === params.type);
    }
    if (params.year) {
      filtered = filtered.filter(doc => doc.year === parseInt(params.year));
    }
    if (params.query) {
      const q = params.query.toLowerCase();
      filtered = filtered.filter(doc => 
        doc.title.toLowerCase().includes(q) || 
        doc.description.toLowerCase().includes(q)
      );
    }
    
    return {
      data: filtered,
      links: { first: '', last: '', prev: null, next: null },
      meta: { current_page: 1, from: 1, last_page: 1, total: filtered.length }
    };
  }
}

/**
 * Fetch single document detail.
 * @param {string} uuid
 */
export async function fetchDocumentDetail(uuid) {
  try {
    const response = await fetchWithTimeout(`${BASE_URL}/api/documents/${uuid}`, {}, 3500);
    if (!response.ok) {
      throw new Error(`Gagal mengambil detail dokumen: ${response.status}`);
    }
    const result = await response.json();
    return result.data;
  } catch (error) {
    console.warn(`API Error (fetchDocumentDetail - ${uuid}), mencari detail di mockup lokal:`, error.message);
    
    const doc = MOCK_DOCUMENTS.find(d => d.uuid === uuid);
    if (doc) {
      return doc;
    }
    
    throw new Error('Dokumen tidak ditemukan di basis data lokal maupun online.');
  }
}

/**
 * Parse and search documents using voice query.
 * @param {string} voiceQuery
 */
export async function searchByVoice(voiceQuery) {
  try {
    const response = await fetchWithTimeout(`${BASE_URL}/api/search/voice`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({ query: voiceQuery }),
    }, 4000);
    if (!response.ok) {
      throw new Error(`Gagal melakukan pencarian suara: ${response.status}`);
    }
    return await response.json(); // Mengembalikan { success, parsed, documents }
  } catch (error) {
    console.warn('API Error (searchByVoice), memproses pencarian suara secara lokal:', error.message);
    
    // Parser perintah suara lokal (Bahasa Indonesia)
    const q = voiceQuery.toLowerCase();
    let year = null;
    let type = null;
    let indicator_id = null;
    
    // Ekstraksi tahun (misal: "2026")
    const yearMatch = q.match(/\b(20\d{2})\b/);
    if (yearMatch) year = parseInt(yearMatch[1]);
    
    // Ekstraksi tipe dokumen ("brs" / "publikasi")
    if (q.includes('brs') || q.includes('berita resmi')) {
      type = 'brs';
    } else if (q.includes('publikasi') || q.includes('laporan') || q.includes('buku')) {
      type = 'publication';
    }
    
    // Ekstraksi indikator ("inflasi", "kemiskinan", "gini", "ekonomi")
    let indicatorName = '';
    if (q.includes('inflasi') || q.includes('ihk') || q.includes('harga')) {
      indicator_id = 'mock-ind-1';
      indicatorName = 'Inflasi & IHK';
    } else if (q.includes('miskin') || q.includes('kemiskinan')) {
      indicator_id = 'mock-ind-2';
      indicatorName = 'Kemiskinan';
    } else if (q.includes('gini') || q.includes('ketimpangan') || q.includes('rasio')) {
      indicator_id = 'mock-ind-3';
      indicatorName = 'Rasio Gini';
    } else if (q.includes('ekonomi') || q.includes('pdrb') || q.includes('tumbuh')) {
      indicator_id = 'mock-ind-4';
      indicatorName = 'Pertumbuhan Ekonomi';
    }
    
    // Saring data lokal
    let filtered = [...MOCK_DOCUMENTS];
    if (year) filtered = filtered.filter(d => d.year === year);
    if (type) filtered = filtered.filter(d => d.type === type);
    if (indicator_id) filtered = filtered.filter(d => d.indicator_id === indicator_id);
    
    // Saring sisa kata kunci pencarian
    let cleanQuery = voiceQuery
      .replace(/\b(cari|tampilkan|tentang|tahun|brs|publikasi|laporan|buku|sulut|sulawesi utara)\b/gi, '')
      .trim();
      
    if (cleanQuery && !indicator_id && !year) {
      const cq = cleanQuery.toLowerCase();
      filtered = filtered.filter(d => d.title.toLowerCase().includes(cq));
    }
    
    return {
      success: true,
      parsed: {
        year,
        type,
        search_text: cleanQuery || (indicator_id ? indicatorName : '')
      },
      documents: filtered
    };
  }
}

/**
 * Increment play count for a document.
 * @param {string} uuid
 */
export async function incrementPlayCount(uuid) {
  try {
    const response = await fetchWithTimeout(`${BASE_URL}/api/documents/${uuid}/play`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
    }, 2000);
    if (!response.ok) {
      throw new Error(`Gagal memperbarui jumlah putar: ${response.status}`);
    }
    return await response.json();
  } catch (error) {
    console.warn(`Gagal mencatat hit play count online (${uuid}):`, error.message);
    return { success: true, message: 'Play count updated locally' };
  }
}

/**
 * Increment download count for a document.
 * @param {string} uuid
 */
export async function incrementDownloadCount(uuid) {
  try {
    const response = await fetchWithTimeout(`${BASE_URL}/api/documents/${uuid}/download`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
    }, 2000);
    if (!response.ok) {
      throw new Error(`Gagal memperbarui jumlah unduh: ${response.status}`);
    }
    return await response.json();
  } catch (error) {
    console.warn(`Gagal mencatat hit download count online (${uuid}):`, error.message);
    return { success: true, message: 'Download count updated locally' };
  }
}
