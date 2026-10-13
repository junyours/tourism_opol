import React, { useEffect, useState, useRef, useMemo, useCallback, memo } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity,
  ActivityIndicator, Linking, Dimensions, Animated, FlatList,
  TextInput, Alert, Modal, StatusBar, AppState,
} from 'react-native';
import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useRouter, useLocalSearchParams, useFocusEffect } from 'expo-router';
import { spotsApi, reviewsApi } from '../../../services/api';
import { useAuthStore } from '../../../stores/authStore';
import PaymentCelebration from '../../../../components/PaymentCelebration'; // adjust path

const { width: SW, height: SH } = Dimensions.get('window');
const HERO_H = SH * 0.52;

const T = {
  coral:    '#e85d4f',
  coralDk:  '#c73e2f',
  teal:     '#c73e2f',
  tealLight:'#e85d4f',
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

// ── Expandable comment ─────────────────────────────────────────
// Long comments truncate to 3 lines with a "See more" toggle. Whether
// truncation actually happened is detected via onTextLayout (real
// rendered line count) rather than guessed from character count — a
// comment made of many short words can wrap past 3 lines well under any
// character threshold, which would otherwise leave it silently clipped
// with no way to expand it at all.
function ExpandableComment({ text, expanded, onToggle, style }: {
  text: string; expanded: boolean; onToggle: () => void; style: any;
}) {
  const [isTruncated, setIsTruncated] = useState(false);
  return (
    <View>
      <Text
        style={style}
        numberOfLines={expanded ? undefined : 3}
        onTextLayout={(e) => {
          if (!expanded && e.nativeEvent.lines.length > 3) {
            setIsTruncated(true);
          }
        }}
      >
        {text}
      </Text>
      {isTruncated && (
        <TouchableOpacity onPress={onToggle} activeOpacity={0.7} style={{ marginTop: 4 }}>
          <Text style={{ color: T.coral, fontWeight: '700', fontSize: 12 }}>
            {expanded ? 'See less' : 'See more'}
          </Text>
        </TouchableOpacity>
      )}
    </View>
  );
}

// ── One review in the general list (memoized) ──────────────────
// Typing in the review box re-renders the whole screen on every keystroke;
// memoizing each card means the existing reviews are skipped instead of
// being rebuilt each time.
const ReviewItem = memo(function ReviewItem({ r, isMine, expanded, onToggle, onMenu }: {
  r: any; isMine: boolean; expanded: boolean;
  onToggle: (id: string) => void; onMenu: (r: any) => void;
}) {
  return (
    <TouchableOpacity
      style={s.reviewCard}
      activeOpacity={r.comment ? 0.85 : 1}
      onPress={() => { if (r.comment) onToggle(r.id); }}
    >
      <View style={s.reviewHeader}>
        <View style={[s.avatar, isMine && { backgroundColor: T.coral }]}>
          <Text style={s.avatarTxt}>{isMine ? 'You' : (r.user_name ?? 'A')[0].toUpperCase()}</Text>
        </View>
        <View style={{ flex: 1 }}>
          <Text style={s.reviewerName} numberOfLines={1}>
            {isMine
              ? (r.is_anonymous ? (r.anonymous_name || 'Anonymous Traveler') : 'Your Review')
              : (r.user_name ?? 'Anonymous')}
          </Text>
          {isMine && r.is_anonymous && (
            <Text style={s.reviewerNameSub}>(Your review)</Text>
          )}
          <StarRating rating={r.rating ?? 0} size={13} />
        </View>
        {r.created_at && (
          <Text style={s.reviewDate}>
            {new Date(r.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })}
          </Text>
        )}
        {isMine && (
          <TouchableOpacity onPress={() => onMenu(r)} style={{ padding: 6 }}>
            <Ionicons name="ellipsis-vertical" size={16} color={T.ink3} />
          </TouchableOpacity>
        )}
      </View>
      {r.comment && (
        <ExpandableComment
          text={r.comment}
          expanded={expanded}
          onToggle={() => onToggle(r.id)}
          style={s.reviewComment}
        />
      )}
    </TouchableOpacity>
  );
});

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

// ── Visit Picker Sheet ─────────────────────────────────────────
// Popup shown only when there are 2+ unreviewed visits to choose between
// (a single unreviewed visit auto-selects itself with no popup at all) —
// keeps the spot page itself from growing long with an inline list, and
// matches the same slide-up-sheet pattern already used for ActionSheet.
function VisitPickerSheet({ visible, visits, onClose, onSelect }: {
  visible: boolean;
  visits: { id: string; visited_at: string }[];
  onClose: () => void;
  onSelect: (visitId: string) => void;
}) {
  return (
    <Modal transparent visible={visible} animationType="slide" onRequestClose={onClose}>
      <TouchableOpacity style={as.overlay} activeOpacity={1} onPress={onClose}>
        <View style={as.sheet}>
          <View style={as.handle} />
          <Text style={vp.title}>Which visit would you like to review?</Text>
          <ScrollView style={{ maxHeight: 320 }}>
            {visits.map((v, i) => (
              <React.Fragment key={v.id}>
                <TouchableOpacity style={as.item} onPress={() => onSelect(v.id)} activeOpacity={0.7}>
                  <View style={[as.itemIcon, { backgroundColor: T.coral + '15' }]}>
                    <Ionicons name="calendar-outline" size={18} color={T.coral} />
                  </View>
                  <Text style={[as.itemText, { color: T.ink }]}>
                    {new Date(v.visited_at).toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' })}
                  </Text>
                  <Ionicons name="chevron-forward" size={16} color={T.ink3} />
                </TouchableOpacity>
                {i < visits.length - 1 && <View style={as.sep} />}
              </React.Fragment>
            ))}
          </ScrollView>
          <TouchableOpacity style={as.cancel} onPress={onClose} activeOpacity={0.7}>
            <Text style={as.cancelText}>Cancel</Text>
          </TouchableOpacity>
        </View>
      </TouchableOpacity>
    </Modal>
  );
}

const vp = StyleSheet.create({
  title: { fontSize: 15, fontWeight: '700', color: T.ink, textAlign: 'center', marginBottom: 4 },
});

// ── Swipeable image hero — same pattern as SlideHero in login ──
// Memoized, and it only auto-advances while this screen is on top and the
// app is open (it used to keep ticking - and animating on the JS thread -
// even after you navigated away). The progress bar now runs on the native
// thread too.
const SpotImageHero = memo(function SpotImageHero({
  images,
  spot,
  onBack,
  insetTop,
  scrollY,
  active,
}: {
  images: string[];
  spot: any;
  onBack: () => void;
  insetTop: number;
  scrollY: Animated.Value;
  active: boolean;
}) {
  const flatRef = useRef<FlatList>(null);
  const curr    = useRef(0);
  const [dot, setDot] = useState(0);
  const progress = useRef(new Animated.Value(0)).current;
  const animRef  = useRef<Animated.CompositeAnimation | null>(null);

  const startProgress = useCallback(() => {
    animRef.current?.stop();
    progress.setValue(0);
    animRef.current = Animated.timing(progress, {
      toValue: 1, duration: 4000, useNativeDriver: true,
    });
    animRef.current.start();
  }, [progress]);

  useEffect(() => {
    if (images.length <= 1 || !active) {
      animRef.current?.stop();
      return;
    }
    startProgress();
    const timer = setInterval(() => {
      curr.current = (curr.current + 1) % images.length;
      flatRef.current?.scrollToIndex({ index: curr.current, animated: true });
      setDot(curr.current);
      startProgress();
    }, 4000);
    return () => {
      clearInterval(timer);
      animRef.current?.stop();
    };
  }, [images, active, startProgress]);

  const onScroll = (e: any) => {
    const idx = Math.round(e.nativeEvent.contentOffset.x / SW);
    if (idx !== curr.current) {
      curr.current = idx;
      setDot(idx);
      if (active && images.length > 1) startProgress();
    }
  };

  const heroScale = scrollY.interpolate({
    inputRange: [-100, 0],
    outputRange: [1.1, 1],
    extrapolate: 'clamp',
  });

  const rating = Number(spot?.average_rating ?? 0);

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
              keyExtractor={(uri, i) => `${i}-${uri}`}
              getItemLayout={(_, index) => ({ length: SW, offset: SW * index, index })}
              initialNumToRender={1}
              maxToRenderPerBatch={2}
              windowSize={3}
              renderItem={({ item }) => (
                <View style={{ width: SW, height: HERO_H }}>
                  <Image
                    source={{ uri: item }}
                    style={StyleSheet.absoluteFillObject}
                    contentFit="cover"
                    transition={250}
                    cachePolicy="memory-disk"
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

            {/* Progress bar (slides in from the left, native-driven) */}
            {images.length > 1 && (
              <View style={ih.progressTrack}>
                <Animated.View style={[ih.progressBar, {
                  width: SW,
                  transform: [{ translateX: progress.interpolate({ inputRange: [0, 1], outputRange: [-SW, 0] }) }],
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
          <LinearGradient colors={['#e85d4f', '#c73e2f']} style={StyleSheet.absoluteFillObject}>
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
  const { user: currentUser } = useAuthStore();

  const { id, autoReview, from, visitId } = useLocalSearchParams<{ id: string; autoReview?: string; from?: string; visitId?: string }>();

  const cameFromMap = from === 'map';

  const [spot, setSpot]               = useState<any>(null);
  const [reviews, setReviews]         = useState<any[]>([]);
  const [nearby, setNearby]           = useState<any[]>([]);
  const [loading, setLoading]         = useState(true);
  const [error, setError]             = useState(false);
  const [hasVisited, setHasVisited]   = useState(false);
  const [hasReviewed, setHasReviewed] = useState(false);
  // Tracks whether the CURRENTLY OPEN FORM is editing an existing review,
  // vs. starting a brand new one. Distinct from hasReviewed (which just
  // means "this spot has SOME review from me, somewhere" — true even
  // while starting a fresh review for a different, unreviewed visit) and
  // from effectiveVisitId (which is set for both new AND edit flows). Set
  // true only when load() populates an existing myReview or when
  // explicitly editing via the "..." menu; set false by
  // startNewReviewForVisit() whenever beginning a genuinely new review.
  const [isEditingExisting, setIsEditingExisting] = useState(false);
  // The specific review object currently targeted for edit/delete via the
  // "..." action sheet. Previously the action sheet was hardwired to
  // always act on `myReview` (the single most-recently-loaded review),
  // which meant only ONE of a tourist's possibly-several reviews for this
  // spot could ever be edited or deleted — the rest, shown further down
  // in the general list, had no way to be managed at all. Setting this
  // explicitly whenever ANY of the tourist's own review cards opens the
  // action sheet (not just the featured one) lets every review be
  // managed, not just the most recent.
  const [editingReview, setEditingReview] = useState<any>(null);
  // Tracks which review comments (by review id) are currently expanded
  // past their default truncated preview.
  const [expandedComments, setExpandedComments] = useState<Set<string>>(new Set());
  // How many of the general review list's entries are currently shown —
  // starts at 10, grows by 10 each time "Load more" is tapped, so a spot
  // with many reviews doesn't dump them all on screen at once.
  // Real server-side pagination for the reviews list — page 1 comes
  // bundled with the initial spot load(); switching pages fetches that
  // specific page from the dedicated reviews endpoint on demand.
  const [reviewsPage, setReviewsPage]   = useState(1);
  const [reviewsMeta, setReviewsMeta]   = useState({ current_page: 1, last_page: 1, total: 0 });
  const [reviewsPageLoading, setReviewsPageLoading] = useState(false);

  const goToReviewsPage = async (page: number) => {
    if (page === reviewsPage || page < 1 || page > reviewsMeta.last_page) return;
    if (page === 1) {
      // Page 1 is already loaded as part of the initial spot load — no
      // need for a separate request, just re-run load() to refresh it.
      load();
      return;
    }
    setReviewsPageLoading(true);
    try {
      const res = await spotsApi.reviews(id, page);
      setReviews(res.data?.data ?? []);
      setReviewsMeta(res.data?.meta ?? reviewsMeta);
      setReviewsPage(page);
    } catch {
      // Non-fatal — just leave the current page's content showing.
    } finally {
      setReviewsPageLoading(false);
    }
  };

  const toggleCommentExpanded = useCallback((reviewId: string) => {
    setExpandedComments(prev => {
      const next = new Set(prev);
      if (next.has(reviewId)) next.delete(reviewId);
      else next.add(reviewId);
      return next;
    });
  }, []);

  const openReviewMenu = useCallback((r: any) => {
    setEditingReview(r);
    setShowActionSheet(true);
  }, []);
  const [myReview, setMyReview]       = useState<any>(null);
  const [myAverageRating, setMyAverageRating] = useState<number | null>(null);
  const [myReviewCount, setMyReviewCount]     = useState(0);
  // Every one of this tourist's own visits to this spot, each flagged with
  // whether it already has a review — powers the "which visit would you
  // like to review?" picker for when they arrive here normally (no
  // visitId in the URL) but have multiple unreviewed check-ins.
  const [myVisits, setMyVisits]               = useState<any[]>([]);
  const [selectedVisitId, setSelectedVisitId] = useState('');
  const [showVisitPicker, setShowVisitPicker] = useState(false);

  const [reviewExpanded, setReviewExpanded]     = useState(false);
  const [reviewRating, setReviewRating]         = useState(0);
  const [reviewComment, setReviewComment]       = useState('');
  const [reviewSubmitting, setReviewSubmitting] = useState(false);
  const [celebrateReview, setCelebrateReview]   = useState(false);   // gentle chime + confetti for a NEW review
  const [reviewError, setReviewError]           = useState('');
  const [showActionSheet, setShowActionSheet]   = useState(false);
  const [isAnonymous, setIsAnonymous]           = useState(false);
  const [anonymousName, setAnonymousName]       = useState('');
  const [shuffling, setShuffling]               = useState(false);

  const autoReviewFired = useRef(false);
  const scrolledForReview = useRef(false);
  const scrollY         = useRef(new Animated.Value(0)).current;
  const scrollRef        = useRef<any>(null);
  const [reviewSectionY, setReviewSectionY] = useState(0);

  const headerOpacity = scrollY.interpolate({
    inputRange: [HERO_H - 100, HERO_H - 30],
    outputRange: [0, 1],
    extrapolate: 'clamp',
  });

  // Only the newest load() may update the screen - a slow older response
  // (e.g. right after submitting a review, or switching spots) can't
  // overwrite a newer one, and nothing updates after the screen is closed.
  const reqId = useRef(0);
  useEffect(() => () => { reqId.current++; }, []);

  const load = () => {
    if (!id) return;
    const my = ++reqId.current;
    spotsApi.show(id, visitId ? { visit_id: visitId } : undefined)
      .then(r => {
        if (my !== reqId.current) return;
        const spotData = r.data?.spot ?? r.data?.data ?? r.data;
        setSpot(spotData);
        setReviews(r.data?.reviews ?? []);
        setReviewsMeta(r.data?.reviews_meta ?? { current_page: 1, last_page: 1, total: 0 });
        setReviewsPage(1);
        setNearby(r.data?.nearby ?? []);
        setHasVisited(r.data?.has_visited ?? false);
        setHasReviewed(r.data?.has_reviewed ?? false);
        setMyReview(r.data?.my_review ?? null);
        setMyAverageRating(r.data?.my_average_rating ?? null);
        setMyReviewCount(r.data?.my_review_count ?? 0);
        setMyVisits(r.data?.my_visits ?? []);
        if (r.data?.my_review) {
          setReviewRating(r.data.my_review.rating);
          setReviewComment(r.data.my_review.comment || '');
          // Pre-load the existing review's anonymity choice so opening
          // Edit doesn't silently reshuffle or reset it — the tourist
          // only gets a new alias if they explicitly tap Shuffle.
          setIsAnonymous(!!r.data.my_review.is_anonymous);
          setAnonymousName(r.data.my_review.anonymous_name || '');
          setIsEditingExisting(true);
          setEditingReview(r.data.my_review);
        } else {
          setReviewRating(0);
          setReviewComment('');
          setIsAnonymous(false);
          setAnonymousName('');
          setIsEditingExisting(false);
          setEditingReview(null);
        }
      })
      .catch(() => { if (my === reqId.current) setError(true); })
      .finally(() => { if (my === reqId.current) setLoading(false); });
  };

  // If this screen instance gets reused for a second "Review this spot"
  // notification tap (same spot, different visit) rather than being fully
  // remounted, these one-time refs would otherwise still be `true` from
  // the first visit — silently skipping the auto-expand/auto-scroll
  // behavior on every repeat visit. Resetting them whenever visitId
  // changes keeps that working correctly every time.
  useEffect(() => {
    autoReviewFired.current   = false;
    scrolledForReview.current = false;
    setReviewSectionY(0);
    setSelectedVisitId('');
    setShowVisitPicker(false);
  }, [visitId]);

  useEffect(() => { load(); }, [id, visitId]);

  // If there's exactly ONE unreviewed visit and no visitId came from a
  // notification link, just use it automatically — no need to make the
  // tourist pick from a list of one. The picker only shows up when there
  // are genuinely multiple unreviewed visits to choose between.
  const unreviewedVisits = myVisits.filter((v: any) => !v.reviewed);
  // The general list excludes whichever review is already shown in the
  // featured "Your Review" card above, to avoid showing it twice.
  const otherReviews = reviews.filter((r: any) => r.id !== myReview?.id);
  useEffect(() => {
    if (!visitId && !selectedVisitId && unreviewedVisits.length === 1) {
      setSelectedVisitId(unreviewedVisits[0].id);
    }
    // selectedVisitId is intentionally in this dependency array: cancelling
    // a review clears selectedVisitId back to '' (see handleCancelReview),
    // and without re-running this effect at that point, the single
    // remaining unreviewed visit would never get re-selected — leaving
    // effectiveVisitId permanently empty and silently breaking the
    // "Write a Review" button's onPress (it would fall through both
    // branches, doing nothing, while still showing normal press feedback).
  }, [myVisits, visitId, selectedVisitId]);

  // The visit actually used for review submission — a notification's
  // visitId takes priority, then whatever the tourist picked locally.
  const effectiveVisitId = visitId || selectedVisitId;

  const shuffleAnonymousName = async () => {
    setShuffling(true);
    try {
      const res = await reviewsApi.randomAnonymousName();
      setAnonymousName(res.data?.name ?? '');
    } catch {
      // Non-fatal — backend generates one server-side if none is sent.
    } finally {
      setShuffling(false);
    }
  };

  // Fetch an initial alias the moment anonymity is turned on for a NEW
  // review (anonymousName starts empty). When editing an already-anonymous
  // review, load() above has already pre-filled anonymousName, so this
  // won't fire and silently swap out the existing stable alias.
  useEffect(() => {
    if (isAnonymous && !anonymousName) {
      shuffleAnonymousName();
    }
  }, [isAnonymous]);

  // Step 1: expand the review form once, when arriving via a notification's
  // "Review this spot" deep link. Only ever runs once per screen visit.
  useEffect(() => {
    if (!loading && spot && autoReview === 'true' && hasVisited && !autoReviewFired.current) {
      autoReviewFired.current = true;
      // Only force a blank form if this specific visit has no review yet.
      // If it's already reviewed (e.g. re-tapping an older notification),
      // load() has already correctly pre-filled myReview's real data —
      // don't wipe that out.
      if (!hasReviewed && visitId) {
        startNewReviewForVisit(visitId);
      } else {
        setReviewExpanded(true);
      }
      router.setParams({ autoReview: undefined });
    }
  }, [loading, spot, autoReview, hasVisited]);

  // Step 2: scroll down to the review form — kept as its OWN effect,
  // independent of the guard above. The Reviews section sits behind
  // several other sections (About, Details, Amenities, Activities,
  // Nearby), so its onLayout measurement (reviewSectionY) often isn't
  // ready yet the instant the form expands — tying the scroll to the same
  // one-time guard as step 1 meant it fired immediately with a stale/zero
  // reviewSectionY (landing around the "About" section instead), and once
  // the real measurement came in afterward, the scroll never got a chance
  // to correct itself. This effect instead waits until it actually HAS a
  // real (non-zero) measured position before scrolling, exactly once.
  useEffect(() => {
    if (reviewExpanded && reviewSectionY > 0 && !scrolledForReview.current) {
      scrolledForReview.current = true;
      // onLayout's y is relative to the `content` container (which starts
      // right after the hero image, overlapping it by 20px per `content`'s
      // marginTop: -20) — not the absolute scroll position within the
      // whole ScrollView. Add the hero's height back in to get the real
      // target offset.
      const absoluteY = (HERO_H - 20) + reviewSectionY;
      scrollRef.current?.scrollTo({ y: Math.max(0, absoluteY - 20), animated: true });
    }
  }, [reviewExpanded, reviewSectionY]);

  // Hero images: de-duplicated list, rebuilt only when the URLs themselves
  // change (it used to be a new array on every render, which restarted the
  // hero's slideshow timer on every keystroke in the review box).
  const imagesKey = spot
    ? Array.from(new Set(
        [spot.image_url, ...(spot.images ?? []).map((i: any) => i?.url ?? i?.image_url ?? i)]
          .filter((u: any) => typeof u === 'string' && u),
      )).join('\n')
    : '';
  const images = useMemo<string[]>(() => (imagesKey ? imagesKey.split('\n') : []), [imagesKey]);

  // The hero only auto-advances while this screen is on top and the app is open.
  const [focused, setFocused]     = useState(true);
  const [appActive, setAppActive] = useState(true);
  useFocusEffect(useCallback(() => {
    setFocused(true);
    return () => setFocused(false);
  }, []));
  useEffect(() => {
    const sub = AppState.addEventListener('change', st => setAppActive(st === 'active'));
    return () => sub.remove();
  }, []);

  const handleBack = useCallback(() => { router.back(); }, [router]);

  const handleViewOnMap = () => {
    if (cameFromMap) {
      router.back();
    } else {
      router.push(
        `/(tourist)/map?lat=${spot.latitude}&lng=${spot.longitude}&name=${encodeURIComponent(spot.name)}` as any
      );
    }
  };

  // Closes the form AND reverts any unsaved edits back to the original
  // review (or blank, for a brand-new one) — without this, cancelling out
  // of an edit would leave whatever the tourist had typed/changed sitting
  // in state, silently reappearing if they reopened the form later.
  // Starts a review for a specific UNREVIEWED visit — always resets the
  // form to blank first. Without this, the form's fields could still hold
  // whatever was loaded from a DIFFERENT visit's review (the fallback
  // "most recently reviewed visit" data from initial load), showing an
  // old review's content instead of a fresh blank form for what is
  // unambiguously a brand new review.
  const startNewReviewForVisit = (vId: string) => {
    setSelectedVisitId(vId);
    setReviewRating(0);
    setReviewComment('');
    setIsAnonymous(false);
    setAnonymousName('');
    setIsEditingExisting(false);
    setEditingReview(null);
    setReviewExpanded(true);
  };

  const handleCancelReview = () => {
    setReviewExpanded(false);
    setReviewError('');
    // FIX: without this, once a specific visit was chosen from the picker,
    // that choice stuck around forever — so tapping "Write a Review" again
    // after cancelling would just silently reopen the SAME visit's form
    // instead of re-showing the picker to let the tourist choose again (or
    // pick a different one). Only clears the LOCALLY-picked selection —
    // a notification-driven visitId (a separate URL param) is untouched,
    // so arriving via a notification still correctly returns to that
    // exact visit on cancel, rather than losing that context too.
    setSelectedVisitId('');
    if (myReview) {
      setReviewRating(myReview.rating);
      setReviewComment(myReview.comment || '');
      setIsAnonymous(!!myReview.is_anonymous);
      setAnonymousName(myReview.anonymous_name || '');
      setIsEditingExisting(true);
      setEditingReview(myReview);
    } else {
      setReviewRating(0);
      setReviewComment('');
      setIsAnonymous(false);
      setAnonymousName('');
      setIsEditingExisting(false);
      setEditingReview(null);
    }
    // Collapsing the form shrinks its height, shifting all content upward
    // — but the ScrollView's scroll offset doesn't auto-adjust to
    // compensate, so it stays at the same pixel position it was at while
    // the form was open. Scrolling back to the Reviews section on cancel
    // brings the button back into a sensible, visible position. A short
    // delay lets the form's collapse animation/layout settle first.
    setTimeout(() => {
      const absoluteY = (HERO_H - 20) + reviewSectionY;
      scrollRef.current?.scrollTo({ y: Math.max(0, absoluteY - 20), animated: true });
    }, 50);
  };

  const submitReview = async () => {
    if (reviewRating === 0) { setReviewError('Please select a star rating.'); return; }
    if (!isEditingExisting && !effectiveVisitId) {
      setReviewError('Please select which visit you\'re reviewing.');
      return;
    }
    setReviewSubmitting(true); setReviewError('');
    try {
      if (isEditingExisting && editingReview) {
        await reviewsApi.update(editingReview.id, {
          rating: reviewRating,
          comment: reviewComment.trim() || null,
          is_anonymous: isAnonymous,
          // The exact alias previewed/shuffled to below — sent as-is so
          // what the tourist saw is exactly what gets posted.
          anonymous_name: isAnonymous ? anonymousName : null,
        });
      } else {
        await reviewsApi.store({
          tourist_spot_id: id,
          // Ties this review to the specific visit that earned it, so a
          // later separate visit to the same spot can get its own new
          // review instead of overwriting this one.
          visit_id: effectiveVisitId,
          rating: reviewRating,
          comment: reviewComment.trim() || null,
          is_anonymous: isAnonymous,
          anonymous_name: isAnonymous ? anonymousName : null,
        });
        setCelebrateReview(true);   // only a brand-new review celebrates, not an edit
      }
      // FIX: without clearing this, selectedVisitId kept pointing at the
      // visit that was JUST reviewed. The next "Write a Review" tap would
      // then see effectiveVisitId still truthy (from this stale value),
      // skip the picker entirely even with multiple unreviewed visits
      // left, and silently re-submit against that SAME already-reviewed
      // visit — which the backend correctly treats as an update, showing
      // up as "it edited the last review I made" instead of creating a
      // new one for a different, still-unreviewed visit.
      setSelectedVisitId('');
      load(); setReviewExpanded(false);
      // Same fix as handleCancelReview — the form collapsing after a
      // successful submit shifts content up without the scroll position
      // adjusting to match, which can leave content above scrolled out of
      // view. load() will also refresh myVisits/reviews shortly after.
      setTimeout(() => {
        const absoluteY = (HERO_H - 20) + reviewSectionY;
        scrollRef.current?.scrollTo({ y: Math.max(0, absoluteY - 20), animated: true });
      }, 50);
    } catch (err: any) {
      setReviewError(err.response?.data?.message ?? 'Failed to submit review.');
    } finally { setReviewSubmitting(false); }
  };

  const deleteReview = () => {
    if (!editingReview) return;
    Alert.alert('Delete Review', 'Are you sure you want to delete your review?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Delete', style: 'destructive', onPress: async () => {
        try { await reviewsApi.delete(editingReview.id); load(); }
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
      {celebrateReview && <PaymentCelebration variant="review" onDone={() => setCelebrateReview(false)} />}

      {/* Sticky Header */}
      <Animated.View style={[s.stickyHeader, { paddingTop: insets.top, opacity: headerOpacity }]}>
        <LinearGradient colors={['#e85d4f', '#c73e2f']} style={StyleSheet.absoluteFillObject} />
        <TouchableOpacity style={s.stickyBack} onPress={handleBack}>
          <Ionicons name="arrow-back" size={20} color={T.white} />
        </TouchableOpacity>
        <Text style={s.stickyTitle} numberOfLines={1}>{spot.name}</Text>
        <View style={{ width: 42 }} />
      </Animated.View>

      <Animated.ScrollView
        ref={scrollRef}
        showsVerticalScrollIndicator={false}
        onScroll={Animated.event([{ nativeEvent: { contentOffset: { y: scrollY } } }], { useNativeDriver: true })}
        scrollEventThrottle={16}
      >
        {/* ── Swipeable image hero ── */}
        <SpotImageHero
          images={images}
          spot={spot}
          onBack={handleBack}
          insetTop={insets.top}
          scrollY={scrollY}
          active={focused && appActive}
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
                <LinearGradient colors={['#e85d4f', '#c73e2f']} style={s.actionBtnInner}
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
                  onPress={() => router.push({ pathname: '/(tourist)/spots/[id]', params: { id: String(n.id) } } as any)}
                  activeOpacity={0.85}>
                  {n.image_url
                    ? <Image source={{ uri: n.image_url }} style={s.nearbyImg} contentFit="cover" cachePolicy="memory-disk" />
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
          <View style={s.section} onLayout={(e) => setReviewSectionY(e.nativeEvent.layout.y)}>
            <View style={s.sectionRow}>
              <Text style={s.sectionTitle}>
                💬 Reviews
                {reviews.length > 0 && (
                  <Text style={{ color: T.ink3, fontWeight: '500', fontSize: 14 }}> ({reviews.length})</Text>
                )}
              </Text>
            </View>

            {/* Spot Average (public, everyone's reviews) vs Your Average
                (private, only this tourist's own reviews across all their
                visits to this spot) — kept as two clearly separate stats
                so it's never ambiguous which one is being shown. */}
            <View style={s.avgStatsRow}>
              <View style={s.avgStatBox}>
                <Text style={s.avgStatLabel}>Spot Average</Text>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 5 }}>
                  <Ionicons name="star" size={16} color="#fbbf24" />
                  <Text style={s.avgStatValue}>{rating > 0 ? rating.toFixed(1) : '—'}</Text>
                </View>
              </View>
              {myAverageRating !== null && (
                <View style={[s.avgStatBox, { padding: 0, overflow: 'hidden' }]}>
                  <LinearGradient
                    colors={[T.coral, T.coralDk]}
                    start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }}
                    style={s.avgStatBoxMineGrad}
                  >
                    <View style={s.avgStatMineIconRow}>
                      <Ionicons name="person-circle" size={13} color="rgba(255,255,255,0.85)" />
                      <Text style={s.avgStatLabelMine}>
                        Your Average{myReviewCount > 1 ? ` · ${myReviewCount}x` : ''}
                      </Text>
                    </View>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 5 }}>
                      <Ionicons name="star" size={16} color="#ffe08a" />
                      <Text style={s.avgStatValueMine}>{myAverageRating.toFixed(1)}</Text>
                    </View>
                  </LinearGradient>
                </View>
              )}
            </View>

            {hasVisited && (unreviewedVisits.length > 0 || reviewExpanded) && (
              <TouchableOpacity
                key={reviewExpanded ? 'cancel-mode' : 'write-mode'}
                style={reviewExpanded ? s.cancelBtn : s.writeBtn}
                onPress={reviewExpanded ? handleCancelReview : () => {
                  if (effectiveVisitId) {
                    startNewReviewForVisit(effectiveVisitId);
                  } else if (unreviewedVisits.length > 1) {
                    setShowVisitPicker(true);
                  }
                }}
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

            {/* Visit picker — shown when the tourist has multiple
                unreviewed visits and arrived here normally (not via a
                notification that already specifies which visit), so they
                can choose which one they're actually reviewing. Rendered
                as a proper popup (VisitPickerSheet, near the bottom of
                this file) rather than inline, so it never pushes the
                page's content down. */}

            {!hasVisited && (
              <View style={s.visitBanner}>
                <Ionicons name="lock-closed-outline" size={15} color={T.ink3} />
                <Text style={s.visitBannerTxt}>Check in to this spot first to leave a review</Text>
              </View>
            )}

            {reviewExpanded && (
              <View style={s.reviewForm}>
                <Text style={s.reviewFormTitle}>{isEditingExisting ? 'Edit Your Review' : 'Share Your Experience'}</Text>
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

                <TouchableOpacity
                  style={s.anonRow}
                  onPress={() => setIsAnonymous(p => !p)}
                  activeOpacity={0.8}
                >
                  <Ionicons
                    name={isAnonymous ? 'checkbox' : 'square-outline'}
                    size={20}
                    color={isAnonymous ? T.coral : T.border}
                  />
                  <View style={{ flex: 1 }}>
                    <Text style={s.anonTitle}>Post anonymously</Text>
                    <Text style={s.anonSub}>
                      {isAnonymous
                        ? 'Shown under a random tourism-themed name instead of your real name.'
                        : 'Shown with your real name and photo.'}
                    </Text>
                  </View>
                </TouchableOpacity>

                {isAnonymous && (
                  <View style={s.aliasRow}>
                    <View style={{ flex: 1 }}>
                      <Text style={s.aliasLabel}>You'll appear as</Text>
                      {shuffling ? (
                        <ActivityIndicator size="small" color={T.coral} style={{ marginTop: 4, alignSelf: 'flex-start' }} />
                      ) : (
                        <Text style={s.aliasName}>{anonymousName || '—'}</Text>
                      )}
                    </View>
                    <TouchableOpacity
                      style={s.shuffleBtn}
                      onPress={shuffleAnonymousName}
                      disabled={shuffling}
                      activeOpacity={0.75}
                    >
                      <Ionicons name="shuffle" size={16} color={T.coral} />
                      <Text style={s.shuffleBtnTxt}>Shuffle</Text>
                    </TouchableOpacity>
                  </View>
                )}

                {!isEditingExisting && !effectiveVisitId && (
                  <View style={s.warnBanner}>
                    <Ionicons name="alert-circle-outline" size={16} color="#f59e0b" />
                    <Text style={s.warnBannerTxt}>
                      Please select which visit you're reviewing before submitting.
                    </Text>
                  </View>
                )}

                {!!reviewError && <Text style={s.reviewError}>{reviewError}</Text>}
                <TouchableOpacity
                  style={[s.submitBtn, (reviewSubmitting || (!isEditingExisting && !effectiveVisitId)) && { opacity: 0.6 }]}
                  onPress={submitReview} disabled={reviewSubmitting || (!isEditingExisting && !effectiveVisitId)} activeOpacity={0.88}>
                  {reviewSubmitting
                    ? <ActivityIndicator size="small" color={T.white} />
                    : <Text style={s.submitBtnTxt}>{isEditingExisting ? 'Update Review' : 'Submit Review'}</Text>
                  }
                </TouchableOpacity>
              </View>
            )}

            {hasReviewed && myReview && !reviewExpanded && (
              <TouchableOpacity
                style={s.myReviewCard}
                activeOpacity={myReview.comment ? 0.85 : 1}
                onPress={() => { if (myReview.comment) toggleCommentExpanded(myReview.id); }}
              >
                <LinearGradient colors={[T.coral + '10', T.coral + '05']} style={StyleSheet.absoluteFillObject} />
                <View style={[s.reviewHeader, { marginBottom: 0 }]}>
                  <View style={[s.avatar, { backgroundColor: T.coral }]}>
                    <Text style={s.avatarTxt}>You</Text>
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={s.reviewerName} numberOfLines={1}>
                      {myReview.is_anonymous ? (myReview.anonymous_name || 'Anonymous Traveler') : 'Your Review'}
                    </Text>
                    {myReview.is_anonymous && (
                      <Text style={s.reviewerNameSub}>(Your review)</Text>
                    )}
                    <StarRating rating={myReview.rating} size={13} />
                  </View>
                  <Text style={s.reviewDate}>
                    {myReview.created_at ? new Date(myReview.created_at).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }) : ''}
                  </Text>
                  <TouchableOpacity onPress={() => { setEditingReview(myReview); setShowActionSheet(true); }} style={{ padding: 6 }}>
                    <Ionicons name="ellipsis-vertical" size={18} color={T.ink3} />
                  </TouchableOpacity>
                </View>
                {myReview.comment && (
                  <ExpandableComment
                    text={myReview.comment}
                    expanded={expandedComments.has(myReview.id)}
                    onToggle={() => toggleCommentExpanded(myReview.id)}
                    style={[s.reviewComment, { marginTop: 10 }]}
                  />
                )}
              </TouchableOpacity>
            )}

            {reviewsPageLoading && (
              <View style={{ paddingVertical: 20, alignItems: 'center' }}>
                <ActivityIndicator size="small" color={T.coral} />
              </View>
            )}

            {!reviewsPageLoading && otherReviews.map((r: any, i: number) => (
              <ReviewItem
                key={r.id ?? i}
                r={r}
                // ANY of the tourist's own reviews (from a different visit than
                // the one loaded as myReview) shows "You" + the "(Your review)" tag.
                isMine={!!currentUser?.id && r.user_id === currentUser.id}
                expanded={expandedComments.has(r.id)}
                onToggle={toggleCommentExpanded}
                onMenu={openReviewMenu}
              />
            ))}

            {reviewsMeta.last_page > 1 && (
              <View style={s.paginationRow}>
                <TouchableOpacity
                  onPress={() => goToReviewsPage(reviewsPage - 1)}
                  disabled={reviewsPage === 1 || reviewsPageLoading}
                  style={[s.pageArrow, (reviewsPage === 1 || reviewsPageLoading) && { opacity: 0.3 }]}
                >
                  <Ionicons name="chevron-back" size={16} color={T.coral} />
                </TouchableOpacity>

                {Array.from({ length: reviewsMeta.last_page }, (_, idx) => idx + 1)
                  .filter(p => Math.abs(p - reviewsPage) <= 2 || p === 1 || p === reviewsMeta.last_page)
                  .reduce((acc: (number | string)[], p, idx, arr) => {
                    if (idx > 0 && (p as number) - (arr[idx - 1] as number) > 1) acc.push(`ellipsis-${p}`);
                    acc.push(p);
                    return acc;
                  }, [])
                  .map((p) => typeof p === 'string' ? (
                    <Text key={p} style={s.pageEllipsis}>…</Text>
                  ) : (
                    <TouchableOpacity
                      key={p}
                      onPress={() => goToReviewsPage(p)}
                      disabled={reviewsPageLoading}
                      style={[s.pageNumBtn, reviewsPage === p && s.pageNumBtnActive]}
                    >
                      <Text style={[s.pageNumTxt, reviewsPage === p && s.pageNumTxtActive]}>{p}</Text>
                    </TouchableOpacity>
                  ))}

                <TouchableOpacity
                  onPress={() => goToReviewsPage(reviewsPage + 1)}
                  disabled={reviewsPage === reviewsMeta.last_page || reviewsPageLoading}
                  style={[s.pageArrow, (reviewsPage === reviewsMeta.last_page || reviewsPageLoading) && { opacity: 0.3 }]}
                >
                  <Ionicons name="chevron-forward" size={16} color={T.coral} />
                </TouchableOpacity>
              </View>
            )}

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
        onEdit={() => {
          setShowActionSheet(false);
          if (editingReview) {
            setReviewRating(editingReview.rating);
            setReviewComment(editingReview.comment || '');
            setIsAnonymous(!!editingReview.is_anonymous);
            setAnonymousName(editingReview.anonymous_name || '');
            setSelectedVisitId(editingReview.visit_id || '');
            setIsEditingExisting(true);
            setReviewExpanded(true);
          }
        }}
        onDelete={() => { setShowActionSheet(false); deleteReview(); }}
      />

      <VisitPickerSheet
        visible={showVisitPicker}
        visits={unreviewedVisits}
        onClose={() => setShowVisitPicker(false)}
        onSelect={(vId) => {
          setShowVisitPicker(false);
          startNewReviewForVisit(vId);
        }}
      />
    </View>
  );
}

// ── SpotImageHero styles ──
const ih = StyleSheet.create({
  dots:         { position: 'absolute', bottom: 40, right: 16, flexDirection: 'column', gap: 5 },
  dot:          { width: 3, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)' },
  dotActive:    { height: 18, backgroundColor: '#e85d4f' },
  progressTrack:{ position: 'absolute', bottom: 28, left: 0, right: 0, height: 2, backgroundColor: 'rgba(255,255,255,0.1)', overflow: 'hidden' },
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
  avgStatsRow:     { flexDirection: 'row', gap: 10, marginBottom: 14 },
  avgStatBox:      { flex: 1, backgroundColor: T.white, borderRadius: 12, padding: 10, gap: 4, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 3, elevation: 1 },
  avgStatBoxMineGrad: { flex: 1, padding: 10, gap: 4, borderRadius: 12, shadowColor: T.coral, shadowOffset: { width: 0, height: 2 }, shadowOpacity: 0.25, shadowRadius: 6, elevation: 3 },
  avgStatMineIconRow: { flexDirection: 'row', alignItems: 'center', gap: 4 },
  avgStatLabel:    { fontSize: 10, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.3 },
  avgStatLabelMine:{ fontSize: 10, fontWeight: '700', color: 'rgba(255,255,255,0.9)', textTransform: 'uppercase', letterSpacing: 0.3 },
  avgStatValue:    { fontSize: 16, fontWeight: '800', color: T.ink },
  avgStatValueMine:{ fontSize: 16, fontWeight: '800', color: T.white },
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
  anonRow:         { flexDirection: 'row', alignItems: 'flex-start', gap: 8, width: '100%', marginTop: 12, backgroundColor: T.sand, borderRadius: 10, padding: 10 },
  anonTitle:       { fontSize: 12.5, fontWeight: '700', color: T.ink },
  anonSub:         { fontSize: 10.5, color: T.ink3, marginTop: 1, lineHeight: 14 },
  aliasRow:        { flexDirection: 'row', alignItems: 'center', gap: 10, width: '100%', marginTop: 8, backgroundColor: T.warmWhite, borderWidth: 1.5, borderColor: T.coral + '40', borderRadius: 10, padding: 10 },
  aliasLabel:      { fontSize: 10, fontWeight: '700', color: T.ink3, textTransform: 'uppercase', letterSpacing: 0.3 },
  aliasName:       { fontSize: 15, fontWeight: '800', color: T.coral, marginTop: 2 },
  shuffleBtn:      { flexDirection: 'row', alignItems: 'center', gap: 4, borderWidth: 1.5, borderColor: T.coral, borderRadius: 20, paddingHorizontal: 10, paddingVertical: 7 },
  shuffleBtnTxt:   { fontSize: 11, fontWeight: '700', color: T.coral },
  warnBanner:      { flexDirection: 'row', alignItems: 'flex-start', gap: 8, width: '100%', marginTop: 12, backgroundColor: '#f59e0b15', borderRadius: 10, padding: 10 },
  warnBannerTxt:   { flex: 1, fontSize: 11.5, color: '#b45309', fontWeight: '600', lineHeight: 16 },
  reviewError:     { color: T.coral, fontSize: 12, marginTop: 8, textAlign: 'center' },
  submitBtn:       { backgroundColor: T.coral, borderRadius: 12, paddingVertical: 13, alignItems: 'center', marginTop: 12 },
  submitBtnTxt:    { color: T.white, fontWeight: '700', fontSize: 15 },

  myReviewCard:    { borderRadius: 16, padding: 14, marginBottom: 12, overflow: 'hidden', borderWidth: 1.5, borderColor: T.coral + '30' },
  reviewCard:      { backgroundColor: T.white, borderRadius: 16, padding: 14, marginBottom: 10, shadowColor: '#000', shadowOffset: { width: 0, height: 1 }, shadowOpacity: 0.05, shadowRadius: 4, elevation: 2 },
  reviewHeader:    { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  avatar:          { width: 38, height: 38, borderRadius: 19, backgroundColor: T.ink2, justifyContent: 'center', alignItems: 'center' },
  avatarTxt:       { color: T.white, fontWeight: '800', fontSize: 12 },
  reviewerName:    { fontWeight: '700', fontSize: 13, color: T.ink, marginBottom: 3 },
  reviewerNameSub: { fontWeight: '500', fontSize: 11.5, color: T.ink3, marginBottom: 2 },
  reviewDate:      { color: T.ink3, fontSize: 11 },
  reviewComment:   { color: T.ink2, fontSize: 13, lineHeight: 20 },

  paginationRow:   { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, paddingVertical: 14, marginBottom: 10, flexWrap: 'wrap' },
  pageArrow:       { width: 30, height: 30, borderRadius: 15, justifyContent: 'center', alignItems: 'center', backgroundColor: T.white, borderWidth: 1, borderColor: T.border },
  pageNumBtn:      { minWidth: 30, height: 30, borderRadius: 15, justifyContent: 'center', alignItems: 'center', paddingHorizontal: 6, backgroundColor: T.white, borderWidth: 1, borderColor: T.border },
  pageNumBtnActive:{ backgroundColor: T.coral, borderColor: T.coral },
  pageNumTxt:      { fontSize: 13, fontWeight: '700', color: T.ink3 },
  pageNumTxtActive:{ color: T.white },
  pageEllipsis:    { fontSize: 13, color: T.ink3, marginHorizontal: 2 },
  noReviews:       { alignItems: 'center', paddingVertical: 28, gap: 6 },
  noReviewsTxt:    { fontSize: 15, fontWeight: '700', color: T.ink3 },
  noReviewsSub:    { fontSize: 12, color: T.ink3, textAlign: 'center', paddingHorizontal: 20, lineHeight: 18 },
});