import React, { useState, useRef, useEffect } from 'react';
import {
  Modal, View, Text, ScrollView, TouchableOpacity,
  StyleSheet, Dimensions, NativeScrollEvent, NativeSyntheticEvent,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { Ionicons } from '@expo/vector-icons';

const { height: SH } = Dimensions.get('window');

interface TermsModalProps {
  visible: boolean;
  onClose: () => void;
  onAgree: () => void;
  type: 'tourist' | 'provider' | 'booking' | 'payment';
}

const TOURIST_TERMS = `1. Acceptance
By creating an account, you agree to these terms. If you do not agree, do not proceed.

2. Account Responsibility
You are responsible for keeping your account credentials secure. You must provide accurate information during registration.

3. Check-in & QR Scanning
Check-ins are recorded for tourism statistics only. You may only check in once per spot per day. QR codes are for personal use only and must not be shared or replicated.

4. Reviews & Ratings
Reviews must be honest and based on your actual experience. Offensive, false, or inappropriate reviews may be removed without notice.

5. Bookings & Payments
Bookings are confirmed only upon successful payment. All payments are processed securely through PayMongo.

6. No Refunds & No Rescheduling
All payments are final. No refunds will be issued under any circumstances. Rescheduling of bookings is not allowed once payment has been confirmed.

7. Privacy
Your personal data (name, visit history, booking records) is collected solely for tourism management purposes of the Municipality of Opol. Data is not sold to third parties.

8. Conduct
You agree to respect the tourist spots, local vendors, and tour guides. Misconduct may result in account suspension.

9. Changes
The Municipality of Opol reserves the right to update these terms at any time. Continued use of the app constitutes acceptance of updated terms.

For concerns, contact us at:
Opol.Tourism.Office@gmail.com`;

const PROVIDER_TERMS = `1. Acceptance
By registering as a local provider, you agree to these terms and commit to representing your business honestly.

2. Business Information
You must provide accurate business name, location, contact details, products, and pricing. False information may result in removal from the platform.

3. Products & Services Listing
All listed products and services must be legal, available, and honestly represented. The platform reserves the right to remove listings that violate local regulations or community standards.

4. Pricing
Prices listed must be the actual prices offered to tourists. Hidden charges not reflected in the app are not allowed.

5. Contact & Availability
You are responsible for responding promptly to tourist inquiries. Failure to honor listed products or services may result in negative reviews and account review.

6. No Refunds & No Rescheduling
All transactions made through the platform are final. No refunds will be issued under any circumstances. Rescheduling is not permitted once a booking is confirmed.

7. Data Use
Your business information will be publicly visible to tourists using the app. Personal contact details will only be shown to registered users.

8. Termination
The platform reserves the right to suspend or remove accounts that violate these terms, receive consistent complaints, or are found to be operating illegally.

For concerns, contact us at:
Opol.Tourism.Office@gmail.com`;

const BOOKING_TERMS = `1. Booking Confirmation
Your booking is only confirmed after successful payment. Incomplete payments will not reserve your slot or guide.

2. Guide Availability
Tour guide availability is checked at the time of booking. Once payment is confirmed, the guide's date is reserved exclusively for you.

3. No Refunds
All payments are final and non-refundable. Once payment is confirmed, no refund will be issued under any circumstances, including no-shows, change of plans, or weather conditions.

4. No Rescheduling
Rescheduling of confirmed bookings is strictly not allowed. Please ensure your selected date and package are correct before proceeding to payment.

5. Guide Reassignment
If a tour guide declines your booking after payment, the admin will reassign another available guide. You will be notified immediately.

6. Tourist Responsibility
You are expected to arrive at the agreed meeting point on time. No-shows will not be refunded or rescheduled.

7. Payment Security
All payments are processed securely through PayMongo. The app does not store your card details.

8. Agreement
By tapping "I Agree & Proceed to Payment," you confirm that you have read, understood, and accepted these booking terms with no exceptions.

For concerns, contact us at:
Opol.Tourism.Office@gmail.com`;

const PAYMENT_TERMS = `1. Payment Timing
This payment is being made after your booking was already approved by the provider(s). Approval reserves your slot; payment confirms it.

2. Downpayment vs. Full Payment
Some bookings require only a 20% downpayment online, with the remainder settled directly with the provider. Others require the full amount online. The exact amount due is shown before you proceed — please review it carefully.

3. No Refunds
All amounts paid through the app are final and non-refundable. This applies to no-shows, change of plans, or weather conditions, and to the downpayment specifically if only a downpayment was charged.

4. No Rescheduling
Rescheduling of an approved and paid booking is not allowed. Please make sure all details are correct before proceeding to payment.

5. Remaining Balance (Downpayment Bookings Only)
If only a 20% downpayment was charged online, the remaining balance is paid directly to the provider, using whatever method they accept, at the time of service.

6. Provider Responsibility
Once paid, the provider(s) associated with this booking are expected to honor the approved date, time, and details. Report any issue to Opol.Tourism.Office@gmail.com.

7. Payment Security
All payments are processed securely through PayMongo. The app does not store your card details.

8. Agreement
By tapping "I Agree & Proceed to Payment," you confirm that you have read, understood, and accepted these payment terms with no exceptions.

For concerns, contact us at:
Opol.Tourism.Office@gmail.com`;

const TITLES: Record<TermsModalProps['type'], string> = {
  tourist:  'Tourist Terms & Conditions',
  provider: 'Provider Terms & Conditions',
  booking:  'Booking & Payment Terms',
  payment:  'Payment Terms',
};

const CONTENT: Record<TermsModalProps['type'], string> = {
  tourist:  TOURIST_TERMS,
  provider: PROVIDER_TERMS,
  booking:  BOOKING_TERMS,
  payment:  PAYMENT_TERMS,
};

export default function TermsModal({ visible, onClose, onAgree, type }: TermsModalProps) {
  const [reachedBottom, setReachedBottom] = useState(false);
  const scrollRef = useRef<ScrollView>(null);

  // FIX: the sheet previously used maxHeight only, so when a terms body
  // was short enough to fit within that cap, the sheet shrank to hug the
  // content instead of staying at a fixed height. With nothing left to
  // scroll, the ScrollView's onScroll handler below never fired, so
  // reachedBottom never flipped to true and the Agree button stayed
  // permanently stuck on "Scroll to bottom to continue" — reading as a
  // broken/non-scrollable modal even though the content was already
  // fully visible. These two track the ScrollView's own viewport height
  // and its content height so we can detect that "already fits, nothing
  // to scroll" case explicitly instead of only reacting to scroll events.
  const [scrollViewHeight, setScrollViewHeight] = useState(0);
  const [contentHeight, setContentHeight]       = useState(0);

  useEffect(() => {
    if (scrollViewHeight > 0 && contentHeight > 0 && contentHeight <= scrollViewHeight) {
      setReachedBottom(true);
    }
  }, [scrollViewHeight, contentHeight]);

  const handleScroll = (e: NativeSyntheticEvent<NativeScrollEvent>) => {
    const { layoutMeasurement, contentOffset, contentSize } = e.nativeEvent;
    const paddingToBottom = 20;
    const isBottom = layoutMeasurement.height + contentOffset.y >= contentSize.height - paddingToBottom;
    if (isBottom) setReachedBottom(true);
  };

  const handleClose = () => {
    setReachedBottom(false);
    setScrollViewHeight(0);
    setContentHeight(0);
    onClose();
  };

  const handleAgree = () => {
    setReachedBottom(false);
    setScrollViewHeight(0);
    setContentHeight(0);
    onAgree();
  };

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={handleClose}>
      <View style={t.overlay}>
        <View style={t.sheet}>
          {/* Header */}
          <LinearGradient colors={['#7a1a1a', '#c73e2f']} style={t.header}>
            <View style={t.headerContent}>
              <Ionicons name="document-text-outline" size={20} color="#fff" />
              <Text style={t.headerTitle}>{TITLES[type]}</Text>
            </View>
            <TouchableOpacity style={t.closeBtn} onPress={handleClose}>
              <Ionicons name="close" size={20} color="#fff" />
            </TouchableOpacity>
          </LinearGradient>

          {/* Scroll hint */}
          {!reachedBottom && (
            <View style={t.scrollHint}>
              <Ionicons name="arrow-down-circle-outline" size={14} color="#e85d4f" />
              <Text style={t.scrollHintTxt}>Please scroll to the bottom to continue</Text>
            </View>
          )}

          {/* Content */}
          <ScrollView
            ref={scrollRef}
            style={t.scroll}
            contentContainerStyle={t.scrollContent}
            onScroll={handleScroll}
            scrollEventThrottle={16}
            showsVerticalScrollIndicator
            onLayout={(e: { nativeEvent: { layout: { height: number } } }) => setScrollViewHeight(e.nativeEvent.layout.height)}
            onContentSizeChange={(_w: number, h: number) => setContentHeight(h)}
          >
            <Text style={t.content}>{CONTENT[type]}</Text>
            <View style={t.bottomSpacer} />
          </ScrollView>

          {/* Footer */}
          <View style={t.footer}>
            <TouchableOpacity
              style={[t.agreeBtn, !reachedBottom && t.agreeBtnDisabled]}
              onPress={handleAgree}
              disabled={!reachedBottom}
              activeOpacity={0.85}
            >
              <LinearGradient
                colors={reachedBottom ? ['#e85d4f', '#c73e2f'] : ['#ccc', '#bbb']}
                style={t.agreeBtnGrad}
                start={{ x: 0, y: 0 }} end={{ x: 1, y: 0 }}
              >
                <Ionicons
                  name={reachedBottom ? 'checkmark-circle-outline' : 'lock-closed-outline'}
                  size={18}
                  color="#fff"
                />
                <Text style={t.agreeBtnTxt}>
                  {reachedBottom
                    ? (type === 'booking' || type === 'payment') ? 'I Agree & Proceed to Payment' : 'I Agree & Continue'
                    : 'Scroll to bottom to continue'}
                </Text>
              </LinearGradient>
            </TouchableOpacity>
            <TouchableOpacity style={t.declineBtn} onPress={handleClose}>
              <Text style={t.declineBtnTxt}>Decline</Text>
            </TouchableOpacity>
          </View>
        </View>
      </View>
    </Modal>
  );
}

const t = StyleSheet.create({
  overlay:         { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  // FIX: height (fixed) instead of maxHeight — see the comment above
  // scrollViewHeight/contentHeight for why maxHeight alone broke the
  // scroll-to-unlock detection on short terms bodies.
  sheet:           { backgroundColor: '#fff', borderTopLeftRadius: 24, borderTopRightRadius: 24, height: SH * 0.85, overflow: 'hidden' },
  header:          { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 20, paddingVertical: 16 },
  headerContent:   { flexDirection: 'row', alignItems: 'center', gap: 10, flex: 1 },
  headerTitle:     { color: '#fff', fontWeight: '800', fontSize: 15, flex: 1 },
  closeBtn:        { width: 32, height: 32, borderRadius: 16, backgroundColor: 'rgba(255,255,255,0.2)', justifyContent: 'center', alignItems: 'center' },
  scrollHint:      { flexDirection: 'row', alignItems: 'center', gap: 6, backgroundColor: '#fff0ee', paddingHorizontal: 16, paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: '#fce4e1' },
  scrollHintTxt:   { fontSize: 12, color: '#e85d4f', fontWeight: '600', flex: 1 },
  scroll:          { flex: 1 },
  scrollContent:   { padding: 20 },
  content:         { fontSize: 13, color: '#2d1f1c', lineHeight: 22 },
  bottomSpacer:    { height: 20 },
  footer:          { padding: 16, gap: 10, borderTopWidth: 1, borderTopColor: '#fce4e1', backgroundColor: '#fff' },
  agreeBtn:        { borderRadius: 14, overflow: 'hidden' },
  agreeBtnDisabled:{ opacity: 0.7 },
  agreeBtnGrad:    { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 14 },
  agreeBtnTxt:     { color: '#fff', fontWeight: '800', fontSize: 14 },
  declineBtn:      { alignItems: 'center', paddingVertical: 10 },
  declineBtnTxt:   { color: '#9b7b6e', fontWeight: '600', fontSize: 13 },
});