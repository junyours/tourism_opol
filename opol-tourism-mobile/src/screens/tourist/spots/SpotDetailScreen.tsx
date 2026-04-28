import React, { useEffect, useState, useRef, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, Linking, Dimensions, Animated, FlatList,
  TextInput, Alert, Modal, StatusBar,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams } from 'expo-router';
import { spotsApi, reviewsApi } from '../../../services/api';

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.52;

const T = {
  coral:    '#e85d4f',
  coralDk:  '#c73e2f',
  teal:     '#2d6a4f',  
  tealLight:'#40916c',
  success:  '#0e9f6e',
  ink:      '#2d1f1c',
  ink2:     '#5c4038',
  ink3:     '#9b7b6e',
  warmWhite:'#fefcf8',
  sand:     '#f0ebe0',
  border:   '#f0e4dc',
  white:    '#ffffff',
  bg:       '#f5f0eb',
  danger:   '#ef4444',
};

function StarRating({ rating, onRate, size = 14 }: { rating: number; onRate?: (r: number) => void; size?: number }) {
  return (
    <View style={{ flexDirection: 'row', gap: 2 }}>
      {[1, 2, 3, 4, 5].map(i => (
        <TouchableOpacity key={i} onPress={() => onRate?.(i)} disabled={!onRate} activeOpacity={0.7}>
          <Ionicons name={i <= rating ? 'star' : 'star-outline'} size={size} color={i <= rating ? '#fbbf24' : T.border} />
        </TouchableOpacity>
      ))}
    </View>
  );
}

function ActionSheet({ visible, onClose, onEdit, onDelete }: {
  visible: boolean; onClose: () => void; onEdit: () => void; onDelete: () => void;
}) {
  return (
    <Modal transparent visible={visible} animationType="slide" onRequestClose={onClose}>
      <TouchableOpacity style={as.overlay} activeOpacity={1} onPress={onClose}>
        <View style={as.sheet}>
          <View style={as.handle} />
          <TouchableOpacity style={as.item} onPress={onEdit} activeOpacity={0.7}>
            <View style={[as.itemIcon, { backgroundColor: T.coral + '15' }]}>
              <Ionicons name="create-outline" size={20} color={T.coral} />
            </View>
            <Text style={[as.itemText, { color: T.ink }]}>Edit Review</Text>
            <Ionicons name="chevron-forward" size={16} color={T.ink3} />
          </TouchableOpacity>
          <View style={as.sep} />
          <TouchableOpacity style={as.item} onPress={onDelete} activeOpacity={0.7}>
            <View style={[as.itemIcon, { backgroundColor: T.danger + '15' }]}>
              <Ionicons name="trash-outline" size={20} color={T.danger} />
            </View>
            <Text style={[as.itemText, { color: T.danger }]}>Delete Review</Text>
            <Ionicons name="chevron-forward" size={16} color={T.danger} />
          </TouchableOpacity>
          <TouchableOpacity style={as.cancel} onPress={onClose} activeOpacity={0.7}>
            <Text style={as.cancelText}>Cancel</Text>
          </TouchableOpacity>
        </View>
      </TouchableOpacity>
    </Modal>
  );
}

const as = StyleSheet.create({
  overlay:    { flex: 1, backgroundColor: 'rgba(0,0,0,0.45)', justifyContent: 'flex-end' },
  sheet:      { backgroundColor: T.white, borderTopLeftRadius: 24, borderTopRightRadius: 24, paddingHorizontal: 20, paddingBottom: 36, paddingTop: 12 },
  handle:     { width: 40, height: 4, borderRadius: 2, backgroundColor: T.border, alignSelf: 'center', marginBottom: 16 },
  item:       { flexDirection: 'row', alignItems: 'center', gap: 14, paddingVertical: 14 },
  itemIcon:   { width: 40, height: 40, borderRadius: 20, justifyContent: 'center', alignItems: 'center' },
  itemText:   { flex: 1, fontSize: 16, fontWeight: '600' },
  sep:        { height: 1, backgroundColor: T.border, marginVertical: 4 },
  cancel:     { marginTop: 8, paddingVertical: 14, alignItems: 'center', backgroundColor: T.sand, borderRadius: 14 },
  cancelText: { fontSize: 15, fontWeight: '700', color: T.ink3 },
});

// ── Swipeable image hero — same pattern as SlideHero in login ──
const SpotImageHero = memo(function SpotImageHero({
  images,
  spot,
  onBack,
  insetTop,
  scrollY,
}: {
  images: string[];
  spot: any;
  reviews: any[];
  rating: number;
  onBack: () => void;
  insetTop: number;
  scrollY: Animated.Value;
}) {
  const flatRef = useRef<FlatList>(null);
  const timer   = useRef<ReturnType<typeof setInterval> | null>(null);
  const curr    = useRef(0);
  const [dot, setDot] = useState(0);
  const progress = useRef(new Animated.Value(0)).current;
  const animRef  = useRef<Animated.CompositeAnimation | null>(null);

  const startProgress = () => {
    progress.setValue(0);
    animRef.current = Animated.timing(progress, {
      toValue: 1, duration: 4000, useNativeDriver: false,
    });
    animRef.current.start();
  };

  useEffect(() => {
    if (!images.length) return;
    startProgress();
    if (images.length <= 1) return;
    timer.current = setInterval(() => {
      curr.current = (curr.current + 1) % images.length;
      flatRef.current?.scrollToIndex({ index: curr.current, animated: true });
      setDot(curr.current);
      startProgress();
    }, 4000);
    return () => {
      if (timer.current) clearInterval(timer.current);
      if (animRef.current) animRef.current.stop();
    };
  }, [images]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== curr.current) {
      curr.current = idx;
      setDot(idx);
      startProgress();
    }
  };

  const heroScale = scrollY.interpolate({
    inputRange: [-100, 0],
    outputRange: [1.1, 1],
    extrapolate: 'clamp',
  });

  const rating   = Number(spot?.average_rating ?? 0);
  const reviews  = []; // passed via prop in parent render

  return (
    <View style={{ height: HERO_H, overflow: 'hidden' }}>
      <Animated.View style={[StyleSheet.absoluteFillObject, { transform: [{ scale: heroScale }] }]}>
        {images.length > 0 ? (
          <>
            <FlatList
              ref={flatRef}
              data={images}
              horizontal
              pagingEnabled
              showsHorizontalScrollIndicator={false}
              onMomentumScrollEnd={onScroll}
              keyExtractor={(_, i) => `img-${i}`}
              renderItem={({ item }) => (
                <View style={{ width: SW, height: HERO_H }}>
                  <Image
                    source={{ uri: item }}
                    style={StyleSheet.absoluteFillObject}
                    contentFit="cover"
                    transition={600}
                  />
                  <LinearGradient
                    colors={['rgba(0,0,0,0)', 'rgba(0,0,0,0.15)', 'rgba(0,0,0,0.75)']}
                    locations={[0, 0.45, 1]}
                    style={StyleSheet.absoluteFillObject}
                  />
                </View>
              )}
            />

            {/* Vertical dots — right side, same as login */}
            {images.length > 1 && (
              <View style={ih.dots}>
                {images.map((_, i) => (
                  <View key={i} style={[ih.dot, i === dot && ih.dotActive]} />
                ))}
              </View>
            )}

            {/* Progress bar */}
            {images.length > 1 && (
              <View style={ih.progressTrack}>
                <Animated.View style={[ih.progressBar, {
                  width: progress.interpolate({ inputRange: [0, 1], outputRange: ['0%', '100%'] }),
                }]} />
              </View>
            )}

            {/* Image counter pill */}
            {images.length > 1 && (
              <View style={[ih.counterPill, { top: insetTop + 10 }]}>
                <Ionicons name="images-outline" size={11} color="rgba(255,255,255,0.85)" />
                <Text style={ih.counterTxt}>{dot + 1} / {images.length}</Text>
              </View>
            )}
          </>
        ) : (
          <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={StyleSheet.absoluteFillObject}>
            <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center' }}>
              <Text style={{ fontSize: 72 }}>🏖️</Text>
            </View>
          </LinearGradient>
        )}
      </Animated.View>

      {/* Back button */}
      <TouchableOpacity style={[s.heroBack, { top: insetTop + 10 }]} onPress={onBack} activeOpacity={0.85}>
        <View style={s.heroBackCircle}>
          <Ionicons name="arrow-back" size={20} color={T.white} />
        </View>
      </TouchableOpacity>

      {/* Bottom title block */}
      <View style={s.heroBottom}>
        <View style={s.heroTitleBlock}>
          <Text style={s.heroName} numberOfLines={3} adjustsFontSizeToFit minimumFontScale={0.7}>
            {spot?.name}
          </Text>
          {spot?.barangay && (
            <View style={s.heroLocRow}>
              <Ionicons name="location" size={12} color="rgba(255,255,255,0.8)" />
              <Text style={s.heroLoc} numberOfLines={1}>{spot.barangay}, Opol</Text>
            </View>
          )}
        </View>
        {rating > 0 && (
          <View style={s.heroBadge}>
            <Ionicons name="star" size={13} color="#fbbf24" />
            <Text style={s.heroBadgeTxt}>{rating.toFixed(1)}</Text>
          </View>
        )}
      </View>
    </View>
  );
});

export default function SpotDetailScreen() {
  const insets  = useSafeAreaInsets();
  const router  = useRouter();

  const { id, autoReview, from } = useLocalSearchParams<{ id: string; autoReview?: string; from?: string }>();

  const cameFromMap = from === 'map';

  const [spot, setSpot]               = useState<any>(null);
  const [reviews, setReviews]         = useState<any[]>([]);
  const [nearby, setNearby]           = useState<any[]>([]);
  const [loading, setLoading]         = useState(true);
  const [error, setError]             = useState(false);
  const [hasVisited, setHasVisited]   = useState(false);
  const [hasReviewed, setHasReviewed] = useState(false);
  const [myReview, setMyReview]       = useState<any>(null);

  const [reviewExpanded, setReviewExpanded]     = useState(false);
  const [reviewRating, setReviewRating]         = useState(0);
  const [reviewComment, setReviewComment]       = useState('');
  const [reviewSubmitting, setReviewSubmitting] = useState(false);
  const [reviewError, setReviewError]           = useState('');
  const [showActionSheet, setShowActionSheet]   = useState(false);

  const autoReviewFired = useRef(false);
  const scrollY         = useRef(new Animated.Value(0)).current;

  const headerOpacity = scrollY.interpolate({
    inputRange: [HERO_H - 100, HERO_H - 30],
    outputRange: [0, 1],
    extrapolate: 'clamp',
  });

  const load = () => {
    if (!id) return;
    spotsApi.show(id)
      .then(r => {
        const spotData = r.data?.spot ?? r.data?.data ?? r.data;
        setSpot(spotData);
        setReviews(r.data?.reviews ?? []);
        setNearby(r.data?.nearby ?? []);
        setHasVisited(r.data?.has_visited ?? false);
        setHasReviewed(r.data?.has_reviewed ?? false);
        setMyReview(r.data?.my_review ?? null);
        if (r.data?.my_review) {
          setReviewRating(r.data.my_review.rating);
          setReviewComment(r.data.my_review.comment || '');
        } else {
          setReviewRating(0);
          setReviewComment('');
        }
      })
      .catch(() => setError(true))
      .finally(() => setLoading(false));
  };

  useEffect(() => { load(); }, [id]);

  useEffect(() => {
    if (!loading && spot && autoReview === 'true' && hasVisited && !autoReviewFired.current) {
      autoReviewFired.current = true;
      setReviewExpanded(true);
      router.setParams({ autoReview: undefined });
    }
  }, [loading, spot, autoReview, hasVisited]);

  const handleBack = () => { router.back(); };

  const handleViewOnMap = () => {
    if (cameFromMap) {
      router.back();
    } else {
      router.push(
        `/(tourist)/map?lat=${spot.latitude}&lng=${spot.longitude}&name=${encodeURIComponent(spot.name)}` as any
      );
    }
  };

  const submitReview = async () => {
    if (reviewRating === 0) { setReviewError('Please select a star rating.'); return; }
    setReviewSubmitting(true); setReviewError('');
    try {
      if (hasReviewed && myReview) {
        await reviewsApi.update(myReview.id, { rating: reviewRating, comment: reviewComment.trim() || null });
      } else {
        await reviewsApi.store({ tourist_spot_id: id, rating: reviewRating, comment: reviewComment.trim() || null });
      }
      load(); setReviewExpanded(false);
    } catch (err: any) {
      setReviewError(err.response?.data?.message ?? 'Failed to submit review.');
    } finally { setReviewSubmitting(false); }
  };

  const deleteReview = () => {
    Alert.alert('Delete Review', 'Are you sure you want to delete your review?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: async () => {
        try { await reviewsApi.delete(myReview.id); load(); }
        catch { Alert.alert('Error', 'Could not delete review.'); }
      }},
    ]);
  };

  const renderHours = () => {
    if (!spot?.operating_hours) return null;
    try {
      const days    = typeof spot.operating_hours === 'string' ? JSON.parse(spot.operating_hours) : spot.operating_hours;
      const entries = Object.entries(days).filter(([_, v]) => v != null && v !== '');
      if (!entries.length) return <Text style={s.detailValue}>Not specified</Text>;
      return entries.map(([day, hours]: any) => (
        <Text key={day} style={s.detailValue}>{day.charAt(0).toUpperCase() + day.slice(1)}: {hours}</Text>
      ));
    } catch { return <Text style={s.detailValue}>{String(spot.operating_hours)}</Text>; }
  };

  if (loading) return (
    <View style={s.center}><ActivityIndicator size="large" color={T.coral} /></View>
  );

  if (error || !spot) return (
    <View style={s.center}>
      <Text style={{ fontSize: 52 }}>😕</Text>
      <Text style={s.errTitle}>Spot not found</Text>
      <TouchableOpacity style={s.errBtn} onPress={handleBack}>
        <Text style={s.errBtnTxt}>Go Back</Text>
      </TouchableOpacity>
    </View>
  );

  const images: string[] = spot.images?.map((i: any) => i.url ?? i.image_url ?? i).filter((i: any) => typeof i === 'string') ?? [];
  if (spot.image_url && !images.includes(spot.image_url)) images.unshift(spot.image_url);

  const rating   = Number(spot.average_rating ?? 0);
  const hasFee   = Number(spot.entrance_fee ?? 0) > 0;
  const hasPhone = !!spot.contact_phone;
  const hasGPS   = !!spot.latitude && !!spot.longitude;
  const category = typeof spot.category === 'object' ? spot.category?.name : spot.category;

  const mapBtnLabel = cameFromMap ? 'Back to Map' : 'View on Map';
  const mapBtnIcon  = cameFromMap ? 'arrow-back' : 'map';

  return (
    <View style={s.root}>
      <StatusBar barStyle="light-content" />

      {/* Sticky Header */}
      <Animated.View style={[s.stickyHeader, { paddingTop: insets.top, opacity: headerOpacity }]}>
        <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={StyleSheet.absoluteFillObject} />
        <TouchableOpacity style={s.stickyBack} onPress={handleBack}>
          <Ionicons name="arrow-back" size={20} color={T.white} />
        </TouchableOpacity>
        <Text style={s.stickyTitle} numberOfLines={1}>{spot.name}</Text>
        <View style={{ width: 42 }} />
      </Animated.View>

      <Animated.ScrollView
        showsVerticalScrollIndicator={false}
        onScroll={Animated.event([{ nativeEvent: { contentOffset: { y: scrollY } } }], { useNativeDriver: true })}
        scrollEventThrottle={16}
      >
        {/* ── Swipeable image hero ── */}
        <SpotImageHero
          images={images}
          spot={spot}
          reviews={reviews}
          rating={rating}
          onBack={handleBack}
          insetTop={insets.top}
          scrollY={scrollY}
        />

        {/* Content */}
        <View style={s.content}>

          {/* Quick info pills */}
          <ScrollView horizontal showsHorizontalScrollIndicator={false}
            style={{ marginBottom: 16 }} contentContainerStyle={{ gap: 8 }}>
            {category && (
              <View style={s.pill}>
                <Ionicons name="pricetag-outline" size={12} color={T.coral} />
                <Text style={s.pillTxt}>{category}</Text>
              </View>
            )}
            {hasFee && (
              <View style={[s.pill, { backgroundColor: T.success + '15' }]}>
                <Ionicons name="ticket-outline" size={12} color={T.success} />
                <Text style={[s.pillTxt, { color: T.success }]}>₱{spot.entrance_fee} entrance</Text>
              </View>
            )}
            {(spot.total_visits ?? 0) > 0 && (
              <View style={[s.pill, { backgroundColor: '#e0f2fe' }]}>
                <Ionicons name="eye-outline" size={12} color="#0284c7" />
                <Text style={[s.pillTxt, { color: '#0284c7' }]}>{spot.total_visits} visits</Text>
              </View>
            )}
            {hasVisited && (
              <View style={[s.pill, { backgroundColor: T.success + '15' }]}>
                <Ionicons name="checkmark-circle" size={12} color={T.success} />
                <Text style={[s.pillTxt, { color: T.success }]}>You visited</Text>
              </View>
            )}
          </ScrollView>

          {/* Action buttons */}
          <View style={s.actionRow}>
            {hasGPS && (
              <TouchableOpacity style={s.actionBtn} onPress={handleViewOnMap} activeOpacity={0.85}>
                <LinearGradient colors={['#1a3a2a', '#2d5a40']} style={s.actionBtnInner}
                  start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}>
                  <Ionicons name={mapBtnIcon} size={17} color={T.white} />
                  <Text style={s.actionBtnTxt}>{mapBtnLabel}</Text>
                </LinearGradient>
              </TouchableOpacity>
            )}
            {hasPhone && (
              <TouchableOpacity style={s.actionBtnOutline}
                onPress={() => Linking.openURL(`tel:${spot.contact_phone}`)} activeOpacity={0.85}>
                <Ionicons name="call-outline" size={17} color={T.coral} />
                <Text style={s.actionBtnOutlineTxt}>Call</Text>
              </TouchableOpacity>
            )}
          </View>

          <View style={s.divider} />

          {/* About */}
          {spot.description ? (
            <View style={s.section}>
              <Text style={s.sectionTitle}>About</Text>
              <Text style={s.description}>{spot.description}</Text>
            </View>
          ) : null}

          {/* Details card */}
          {(hasFee || spot.operating_hours || hasPhone || spot.contact_email) && (
            <View style={s.detailCard}>
              <Text style={s.detailCardTitle}>📋 Details</Text>
              {hasFee && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="ticket-outline" size={15} color={T.coral} /></View>
                  <View>
                    <Text style={s.detailLabel}>Entrance Fee</Text>
                    <Text style={s.detailValue}>₱{spot.entrance_fee}</Text>
                  </View>
                </View>
              )}
              {spot.operating_hours && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="time-outline" size={15} color={T.coral} /></View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.detailLabel}>Operating Hours</Text>
                    {renderHours()}
                  </View>
                </View>
              )}
              {hasPhone && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="call-outline" size={15} color={T.coral} /></View>
                  <View>
                    <Text style={s.detailLabel}>Contact</Text>
                    <TouchableOpacity onPress={() => Linking.openURL(`tel:${spot.contact_phone}`)}>
                      <Text style={[s.detailValue, { color: T.coral }]}>{spot.contact_phone}</Text>
                    </TouchableOpacity>
                  </View>
                </View>
              )}
              {spot.contact_email && (
                <View style={s.detailRow}>
                  <View style={s.detailIcon}><Ionicons name="mail-outline" size={15} color={T.coral} /></View>
                  <View>
                    <Text style={s.detailLabel}>Email</Text>
                    <Text style={s.detailValue}>{spot.contact_email}</Text>
                  </View>
                </View>
              )}
            </View>
          )}

          {/* Amenities */}
          {spot.amenities?.length > 0 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>🏖️ Amenities</Text>
              <View style={s.tagRow}>
                {spot.amenities.map((a: any, i: number) => (
                  <View key={i} style={s.tag}>
                    <Ionicons name="checkmark" size={11} color={T.teal} />
                    <Text style={s.tagTxt}>{typeof a === 'object' ? a.name : a}</Text>
                  </View>
                ))}
              </View>
            </View>
          )}

          {/* Activities */}
          {spot.activities?.length > 0 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>🎯 Activities</Text>
              <View style={s.tagRow}>
                {spot.activities.map((a: any, i: number) => (
                  <View key={i} style={[s.tag, { backgroundColor: T.coral + '12' }]}>
                    <Text style={[s.tagTxt, { color: T.coral }]}>{typeof a === 'object' ? a.name : a}</Text>
                  </View>
                ))}
              </View>
            </View>
          )}

          {/* Nearby */}
          {nearby.length > 0 && (
            <View style={s.section}>
              <Text style={s.sectionTitle}>📍 Nearby Spots</Text>
              {nearby.map((n: any, i: number) => (
                <TouchableOpacity key={i} style={s.nearbyCard}
                  onPress={() => router.push(`/(tourist)/spots/${n.id}` as any)}
                  activeOpacity={0.85}>
                  {n.image_url
                    ? <Image source={{ uri: n.image_url }} style={s.nearbyImg} contentFit="cover" />
                    : <View style={[s.nearbyImg, { backgroundColor: T.sand, justifyContent: 'center', alignItems: 'center' }]}>
                        <Text style={{ fontSize: 22 }}>🏖️</Text>
                      </View>
                  }
                  <View style={{ flex: 1 }}>
                    <Text style={s.nearbyName} numberOfLines={1}>{n.name}</Text>
                    <Text style={s.nearbyLoc}>{n.barangay}</Text>
                    {Number(n.average_rating) > 0 && (
                      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 3, marginTop: 2 }}>
                        <Ionicons name="star" size={10} color="#fbbf24" />
                        <Text style={{ fontSize: 11, color: T.ink3, fontWeight: '600' }}>{Number(n.average_rating).toFixed(1)}</Text>
                      </View>
                    )}
                  </View>
                  <Ionicons name="chevron-forward" size={16} color={T.ink3} />
                </TouchableOpacity>
              ))}
            </View>
          )}

          {/* Reviews */}
          <View style={s.section}>
            <View style={s.sectionRow}>
              <Text style={s.sectionTitle}>
                💬 Reviews
                {reviews.length > 0 && (
                  <Text style={{ color: T.ink3, fontWeight: '500', fontSize: 14 }}> ({reviews.length})</Text>
                )}
              </Text>
              {rating > 0 && (
                <View style={s.ratingPill}>
                  <Ionicons name="star" size={12} color="#fbbf24" />
                  <Text style={s.ratingPillTxt}>{rating.toFixed(1)}</Text>
                </View>
              )}
            </View>

            {hasVisited && !hasReviewed && (
              <TouchableOpacity
                style={reviewExpanded ? s.cancelBtn : s.writeBtn}
                onPress={() => setReviewExpanded(!reviewExpanded)}
                activeOpacity={0.88}
              >
                {reviewExpanded ? (
                  <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6 }}>
                    <Ionicons name="close-outline" size={16} color={T.ink3} />
                    <Text style={s.cancelBtnTxt}>Cancel</Text>
                  </View>
                ) : (
                  <LinearGradient colors={[T.coral, T.coralDk]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }} style={s.writeBtnInner}>
                    <Ionicons name="star-outline" size={16} color={T.white} />
                    <Text style={s.writeBtnTxt}>Write a Review</Text>
                  </LinearGradient>
                )}
              </TouchableOpacity>
            )}

            {!hasVisited && (
              <View style={s.visitBanner}>
                <Ionicons name="lock-closed-outline" size={15} color={T.ink3} />
                <Text style={s.visitBannerTxt}>Check in to this spot first to leave a review</Text>
              </View>
            )}

            {reviewExpanded && (
              <View style={s.reviewForm}>
                <Text style={s.reviewFormTitle}>{hasReviewed ? 'Edit Your Review' : 'Share Your Experience'}</Text>
                <View style={{ alignItems: 'center', marginVertical: 12 }}>
                  <StarRating rating={reviewRating} onRate={setReviewRating} size={38} />
                  {reviewRating > 0 && (
                    <Text style={s.ratingLabel}>
                      {['', 'Poor', 'Fair', 'Good', 'Very Good', 'Excellent!'][reviewRating]}
                    </Text>
                  )}
                </View>
                <TextInput
                  style={s.reviewInput}
                  placeholder="Share your experience (optional)..."
                  placeholderTextColor={T.ink3}
                  value={reviewComment}
                  onChangeText={setReviewComment}
                  multiline numberOfLines={4}
                  textAlignVertical="top"
                />
                {!!reviewError && <Text style={s.reviewError}>{reviewError}</Text>}
                <TouchableOpacity
                  style={[s.submitBtn, reviewSubmitting && { opacity: 0.6 }]}
                  onPress={submitReview} disabled={reviewSubmitting} activeOpacity={0.88}>
                  {reviewSubmitting
                    ? <ActivityIndicator size="small" color={T.white} />
                    : <Text style={s.submitBtnTxt}>{hasReviewed ? 'Update Review' : 'Submit Review'}</Text>
                  }
                </TouchableOpacity>
              </View>
            )}

            {hasReviewed && myReview && !reviewExpanded && (
              <View style={s.myReviewCard}>
                <LinearGradient colors={[T.coral + '10', T.coral + '05']} style={StyleSheet.absoluteFillObject} />
                <View style={[s.reviewHeader, { marginBottom: 0 }]}>
                  <View style={[s.avatar, { backgroundColor: T.coral }]}>
                    <Text style={s.avatarTxt}>You</Text>
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.reviewerName}>Your Review</Text>
                    <StarRating rating={myReview.rating} size={13} />
                  </View>
                  <Text style={s.reviewDate}>
                    {myReview.created_at ? new Date(myReview.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }) : ''}
                  </Text>
                  <TouchableOpacity onPress={() => setShowActionSheet(true)} style={{ padding: 6 }}>
                    <Ionicons name="ellipsis-vertical" size={18} color={T.ink3} />
                  </TouchableOpacity>
                </View>
                {myReview.comment && <Text style={[s.reviewComment, { marginTop: 10 }]}>{myReview.comment}</Text>}
              </View>
            )}

            {reviews.filter((r: any) => r.user_id !== myReview?.user_id).slice(0, 5).map((r: any, i: number) => (
              <View key={i} style={s.reviewCard}>
                <View style={s.reviewHeader}>
                  <View style={s.avatar}>
                    <Text style={s.avatarTxt}>{(r.user_name ?? 'A')[0].toUpperCase()}</Text>
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.reviewerName}>{r.user_name ?? 'Anonymous'}</Text>
                    <StarRating rating={r.rating ?? 0} size={13} />
                  </View>
                  {r.created_at && (
                    <Text style={s.reviewDate}>
                      {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
                    </Text>
                  )}
                </View>
                {r.comment && <Text style={s.reviewComment}>{r.comment}</Text>}
              </View>
            ))}

            {reviews.length === 0 && !hasReviewed && !reviewExpanded && (
              <View style={s.noReviews}>
                <Text style={{ fontSize: 36 }}>💬</Text>
                <Text style={s.noReviewsTxt}>No reviews yet</Text>
                <Text style={s.noReviewsSub}>
                  {hasVisited ? 'You\'ve visited this spot — share your experience!' : 'Check in to leave a review.'}
                </Text>
              </View>
            )}
          </View>

          <View style={{ height: insets.bottom + 40 }} />
        </View>
      </Animated.ScrollView>

      <ActionSheet
        visible={showActionSheet}
        onClose={() => setShowActionSheet(false)}
        onEdit={() => { setShowActionSheet(false); setReviewExpanded(true); }}
        onDelete={() => { setShowActionSheet(false); deleteReview(); }}
      />
    </View>
  );
}

// ── SpotImageHero styles ──
const ih = StyleSheet.create({
  dots:         { position: 'absolute', bottom: 40, right: 16, flexDirection: 'column', gap: 5 },
  dot:          { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)' },
  dotActive:    { height: 18, backgroundColor: '#e85d4f' },
  progressTrack:{ position: 'absolute', bottom: 28, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.1)' },
  progressBar:  { height: 2, backgroundColor: '#e85d4f', opacity: 0.85 },
  counterPill:  { position: 'absolute', right: 14, flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.45)', borderRadius: 999, paddingHorizontal: 9, paddingVertical: 5 },
  counterTxt:   { color: 'rgba(255,255,255,0.9)', fontSize: 11, fontWeight: '700' },
});

const s = StyleSheet.create({
  root:            { flex: 1, backgroundColor: T.bg },
  center:          { flex: 1, justifyContent: 'center', alignItems: 'center', gap: 10 },
  errTitle:        { fontSize: 18, fontWeight: '700', color: T.ink },
  errBtn:          { marginTop: 12, backgroundColor: T.coral, borderRadius: 999, paddingHorizontal: 28, paddingVertical: 11 },
  errBtnTxt:       { color: T.white, fontWeight: '700', fontSize: 14 },

  stickyHeader:    { position: 'absolute', top: 0, left: 0, right: 0, zIndex: 99, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 16, paddingBottom: 12 },
  stickyBack:      { width: 42, height: 42, borderRadius: 21, justifyContent: 'center', alignItems: 'center' },
  stickyTitle:     { flex: 1, color: T.white, fontWeight: '800', fontSize: 15, textAlign: 'center' },

  heroBack:        { position: 'absolute', left: 16, zIndex: 10 },
  heroBackCircle:  { width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'center', alignItems: 'center' },

  heroBottom:      { position: 'absolute', bottom: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'flex-end', paddingHorizontal: 16, paddingBottom: 36, gap: 10 },
  heroTitleBlock:  { flex: 1 },
  heroName:        { color: T.white, fontWeight: '800', fontSize: 28, lineHeight: 34, textShadowColor: 'rgba(0,0,0,0.6)', textShadowOffset: { width: 0, height: 1 }, textShadowRadius: 6 },
  heroLocRow:      { flexDirection: 'row', alignItems: 'center', gap: 4, marginTop: 4 },
  heroLoc:         { color: 'rgba(255,255,255,0.8)', fontSize: 12 },
  heroBadge:       { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(0,0,0,0.55)', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, marginBottom: 4 },
  heroBadgeTxt:    { color: T.white, fontWeight: '800', fontSize: 14 },
  heroBadgeSub:    { color: 'rgba(255,255,255,0.65)', fontSize: 11 },

  content:         { backgroundColor: T.bg, borderTopLeftRadius: 28, borderTopRightRadius: 28, marginTop: -20, paddingHorizontal: 16, paddingTop: 20 },

  pill:            { flexDirection: 'row', alignItems: 'center', gap: 5, backgroundColor: T.coral + '12', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 5 },
  pillTxt:         { color: T.coral, fontSize: 11, fontWeight: '700' },

  actionRow:       { flexDirection: 'row', gap: 10, marginBottom: 4 },
  actionBtn:       { flex: 1, borderRadius: 14, overflow: 'hidden' },
  actionBtnInner:  { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 13 },
  actionBtnTxt:    { color: T.white, fontWeight: '700', fontSize: 13 },
  actionBtnOutline:{ flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 22, paddingVertical: 13, borderRadius: 14, borderWidth: 1.5, borderColor: T.coral + '60' },
  actionBtnOutlineTxt: { color: T.coral, fontWeight: '700', fontSize: 13 },

  divider:         { height: 1, backgroundColor: T.border, marginVertical: 20 },
  section:         { marginBottom: 24 },
  sectionTitle:    { fontSize: 17, fontWeight: '800', color: T.ink, marginBottom: 12 },
  sectionRow:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 12 },
  description:     { color: T.ink2, fontSize: 14, lineHeight: 23 },

  detailCard:      { backgroundColor: T.white, borderRadius: 18, padding: 16, marginBottom: 24, gap: 14, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 10, elevation: 3 },
  detailCardTitle: { fontSize: 14, fontWeight: '700', color: T.ink, marginBottom: 4 },
  detailRow:       { flexDirection: 'row', alignItems: 'flex-start', gap: 12 },
  detailIcon:      { width: 36, height: 36, borderRadius: 10, backgroundColor: T.coral + '12', justifyContent: 'center', alignItems: 'center' },
  detailLabel:     { color: T.ink3, fontSize: 11, fontWeight: '600', marginBottom: 2 },
  detailValue:     { color: T.ink, fontSize: 13, fontWeight: '600', marginTop: 1 },

  tagRow:          { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  tag:             { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: T.sand, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6 },
  tagTxt:          { fontSize: 12, color: T.ink, fontWeight: '600' },

  nearbyCard:      { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: T.white, borderRadius: 16, padding: 12, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.05, shadowRadius: 6, elevation: 2 },
  nearbyImg:       { width: 60, height: 60, borderRadius: 12 },
  nearbyName:      { fontWeight: '700', fontSize: 13, color: T.ink },
  nearbyLoc:       { color: T.ink3, fontSize: 11, marginTop: 2 },

  ratingPill:      { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: '#fef9c3', paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999 },
  ratingPillTxt:   { color: '#92400e', fontWeight: '700', fontSize: 12 },

  writeBtn:        { borderRadius: 14, overflow: 'hidden', marginBottom: 14 },
  writeBtnInner:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  writeBtnTxt:     { color: T.white, fontWeight: '700', fontSize: 14 },
  cancelBtn:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1.5, borderColor: T.border, borderRadius: 14, paddingVertical: 12, marginBottom: 14 },
  cancelBtnTxt:    { color: T.ink3, fontWeight: '700', fontSize: 14 },

  visitBanner:     { flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: T.sand, borderRadius: 12, padding: 12, marginBottom: 14 },
  visitBannerTxt:  { flex: 1, fontSize: 12, color: T.ink3, lineHeight: 18 },

  reviewForm:      { backgroundColor: T.white, borderRadius: 18, padding: 18, marginBottom: 16, shadowColor: '#000', shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.06, shadowRadius: 10, elevation: 3 },
  reviewFormTitle: { fontSize: 16, fontWeight: '800', color: T.ink, textAlign: 'center' },
  ratingLabel:     { fontSize: 14, fontWeight: '700', color: T.coral, textAlign: 'center', marginTop: 4 },
  reviewInput:     { borderWidth: 1.5, borderColor: T.border, borderRadius: 12, padding: 12, fontSize: 14, color: T.ink, minHeight: 90, textAlignVertical: 'top', backgroundColor: T.warmWhite, marginTop: 8 },
  reviewError:     { color: T.coral, fontSize: 12, marginTop: 8, textAlign: 'center' },
  submitBtn:       { backgroundColor: T.coral, borderRadius: 12, paddingVertical: 13, alignItems: 'center', marginTop: 12 },
  submitBtnTxt:    { color: T.white, fontWeight: '700', fontSize: 15 },

  myReviewCard:    { borderRadius: 16, padding: 14, marginBottom: 12, overflow: 'hidden', borderWidth: 1.5, borderColor: T.coral + '30' },
  reviewCard:      { backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 4, elevation: 2 },
  reviewHeader:    { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  avatar:          { width: 38, height: 38, borderRadius: 19, backgroundColor: T.teal, justifyContent: 'center', alignItems: 'center' },
  avatarTxt:       { color: T.white, fontWeight: '800', fontSize: 12 },
  reviewerName:    { fontWeight: '700', fontSize: 13, color: T.ink, marginBottom: 3 },
  reviewDate:      { color: T.ink3, fontSize: 11 },
  reviewComment:   { color: T.ink2, fontSize: 13, lineHeight: 20 },

  noReviews:       { alignItems: 'center', paddingVertical: 28, gap: 6 },
  noReviewsTxt:    { fontSize: 15, fontWeight: '700', color: T.ink3 },
  noReviewsSub:    { fontSize: 12, color: T.ink3, textAlign: 'center', paddingHorizontal: 20, lineHeight: 18 },
});