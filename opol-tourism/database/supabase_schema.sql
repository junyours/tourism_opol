-- ========================================
-- Opol Tourism Monitoring System
-- Supabase Database Schema
-- WITH SOFT DELETE / ARCHIVING SUPPORT
-- ========================================

-- Enable UUID extension
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

-- ========================================
-- 1. ROLES & PERMISSIONS TABLE
-- ========================================

CREATE TABLE roles (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    name VARCHAR(50) UNIQUE NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- Insert default roles
INSERT INTO roles (name, display_name, description) VALUES
('admin', 'Administrator', 'Full system access'),
('staff', 'Tourism Staff', 'Manage spots, products, events'),
('barangay_staff', 'Barangay Staff', 'Manage barangay-specific content'),
('tourist', 'Tourist', 'Browse and check-in to spots'),
('provider', 'Service Provider', 'Manage own services and products'),
('local_provider', 'Local Provider', 'Public area representatives');

-- ========================================
-- 2. USER PROFILES (Extends Supabase Auth)
-- ========================================

CREATE TABLE profiles (
    id UUID PRIMARY KEY REFERENCES auth.users(id) ON DELETE CASCADE,
    email VARCHAR(255) UNIQUE NOT NULL,
    full_name VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    barangay VARCHAR(100),
    address TEXT,
    bio TEXT,
    avatar_url TEXT,
    
    -- Metadata
    is_active BOOLEAN DEFAULT TRUE,
    is_archived BOOLEAN DEFAULT FALSE,
    email_verified BOOLEAN DEFAULT FALSE,
    last_login TIMESTAMPTZ,
    
    -- Timestamps
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW(),
    deleted_at TIMESTAMPTZ
);

-- ========================================
-- 3. USER ROLES (Many-to-Many)
-- ========================================

CREATE TABLE user_roles (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    user_id UUID NOT NULL REFERENCES profiles(id) ON DELETE CASCADE,
    role_id UUID NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
    assigned_by UUID REFERENCES profiles(id),
    assigned_at TIMESTAMPTZ DEFAULT NOW(),
    UNIQUE(user_id, role_id)
);

-- ========================================
-- 4. CATEGORIES
-- ========================================

CREATE TABLE categories (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    name VARCHAR(100) NOT NULL,
    type VARCHAR(50) NOT NULL, -- 'tourist_spot', 'product', 'service', 'event'
    icon VARCHAR(50),
    color VARCHAR(7),
    description TEXT,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- Insert default categories
INSERT INTO categories (name, type, icon, color) VALUES
('Beach', 'tourist_spot', 'ðŸ–ï¸', '#3498db'),
('Mountain', 'tourist_spot', 'â›°ï¸', '#27ae60'),
('Historical', 'tourist_spot', 'ðŸ›ï¸', '#e74c3c'),
('Recreation', 'tourist_spot', 'ðŸŽ¡', '#9b59b6'),
('Food & Dining', 'product', 'ðŸ½ï¸', '#f39c12'),
('Accommodation', 'product', 'ðŸ¨', '#1abc9c'),
('Transportation', 'service', 'ðŸš—', '#34495e'),
('Entertainment', 'service', 'ðŸŽ­', '#e84393');

-- ========================================
-- 5. TOURIST SPOTS (WITH ARCHIVING)
-- ========================================

CREATE TABLE tourist_attractions (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) UNIQUE NOT NULL,
    description TEXT,
    category_id UUID REFERENCES categories(id),
    
    -- Location
    barangay VARCHAR(100),
    address TEXT,
    latitude DECIMAL(10, 8),
    longitude DECIMAL(11, 8),
    
    -- Media
    image_url TEXT,
    images JSONB DEFAULT '[]', -- Array of image URLs
    
    -- Status
    status VARCHAR(20) DEFAULT 'pending', -- pending, approved, rejected
    is_active BOOLEAN DEFAULT TRUE,
    is_archived BOOLEAN DEFAULT FALSE,
    
    -- Features & Amenities
    amenities JSONB DEFAULT '[]',
    activities JSONB DEFAULT '[]',
    entrance_fee DECIMAL(10, 2),
    operating_hours JSONB,
    
    -- Contact
    contact_person VARCHAR(255),
    contact_phone VARCHAR(20),
    contact_email VARCHAR(255),
    
    -- QR Code
    qr_code_url TEXT,
    qr_code_data TEXT,
    
    -- Weather
    weather_lat DECIMAL(10, 8),
    weather_lng DECIMAL(11, 8),
    
    -- Management
    created_by UUID REFERENCES profiles(id),
    approved_by UUID REFERENCES profiles(id),
    approved_at TIMESTAMPTZ,
    
    -- Timestamps
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW(),
    deleted_at TIMESTAMPTZ,
    
    -- Stats (updated via triggers)
    total_visits INTEGER DEFAULT 0,
    average_rating DECIMAL(3, 2) DEFAULT 0.00
);

-- ========================================
-- 6. PRODUCTS / LOCAL SERVICES (WITH ARCHIVING)
-- ========================================

CREATE TABLE products (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) UNIQUE NOT NULL,
    description TEXT,
    category_id UUID REFERENCES categories(id),
    
    -- Product Details
    price DECIMAL(10, 2),
    unit VARCHAR(50),
    stock_quantity INTEGER,
    
    -- Location & Provider
    provider_id UUID REFERENCES profiles(id),
    provider_type VARCHAR(50), -- 'private', 'public'
    barangay VARCHAR(100),
    location TEXT,
    locations JSONB DEFAULT '[]', -- Multiple locations for public services
    
    -- Media
    image_url TEXT,
    images JSONB DEFAULT '[]',
    
    -- Contact
    contact_person VARCHAR(255),
    contact_phone VARCHAR(20),
    contact_email VARCHAR(255),
    
    -- Status
    status VARCHAR(20) DEFAULT 'pending',
    is_active BOOLEAN DEFAULT TRUE,
    is_archived BOOLEAN DEFAULT FALSE,
    
    -- Management
    created_by UUID REFERENCES profiles(id),
    approved_by UUID REFERENCES profiles(id),
    approved_at TIMESTAMPTZ,
    
    -- Timestamps
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW(),
    deleted_at TIMESTAMPTZ
);

-- ========================================
-- 7. EVENTS (WITH ARCHIVING)
-- ========================================

CREATE TABLE events (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) UNIQUE NOT NULL,
    description TEXT,
    
    -- Event Details
    start_date TIMESTAMPTZ NOT NULL,
    end_date TIMESTAMPTZ NOT NULL,
    location VARCHAR(255),
    venue TEXT,
    
    -- Media
    poster_url TEXT,
    images JSONB DEFAULT '[]',
    
    -- Contact
    contact_person VARCHAR(255),
    contact_phone VARCHAR(20),
    contact_email VARCHAR(255),
    
    -- Settings
    notify_enabled BOOLEAN DEFAULT FALSE,
    max_attendees INTEGER,
    registration_required BOOLEAN DEFAULT FALSE,
    
    -- Status
    status VARCHAR(20) DEFAULT 'upcoming', -- upcoming, ongoing, completed, cancelled
    is_active BOOLEAN DEFAULT TRUE,
    is_archived BOOLEAN DEFAULT FALSE,
    
    -- Management
    created_by UUID REFERENCES profiles(id),
    
    -- Timestamps
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW(),
    deleted_at TIMESTAMPTZ
);

-- ========================================
-- 8. VISIT HISTORY (Tourist Check-ins)
-- ========================================

CREATE TABLE visit_history (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    tourist_id UUID NOT NULL REFERENCES profiles(id) ON DELETE CASCADE,
    tourist_spot_id UUID NOT NULL REFERENCES tourist_attractions(id) ON DELETE CASCADE,
    
    -- Visit Details
    visited_at TIMESTAMPTZ DEFAULT NOW(),
    check_in_method VARCHAR(20), -- 'qr_scan', 'manual'
    duration_minutes INTEGER,
    
    -- Location verification
    latitude DECIMAL(10, 8),
    longitude DECIMAL(11, 8),
    
    -- Notes
    notes TEXT,
    
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ========================================
-- 9. REVIEWS & RATINGS (WITH ARCHIVING)
-- ========================================

CREATE TABLE reviews (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    user_id UUID NOT NULL REFERENCES profiles(id) ON DELETE CASCADE,
    tourist_spot_id UUID REFERENCES tourist_attractions(id) ON DELETE CASCADE,
    product_id UUID REFERENCES products(id) ON DELETE CASCADE,
    
    -- Review Content
    rating INTEGER NOT NULL CHECK (rating >= 1 AND rating <= 5),
    title VARCHAR(255),
    comment TEXT,
    
    -- Media
    images JSONB DEFAULT '[]',
    
    -- Status
    is_visible BOOLEAN DEFAULT TRUE,
    is_archived BOOLEAN DEFAULT FALSE,
    
    -- Management
    flagged BOOLEAN DEFAULT FALSE,
    flagged_reason TEXT,
    
    -- Timestamps
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW(),
    deleted_at TIMESTAMPTZ,
    
    -- Constraint: Must review either spot OR product, not both
    CHECK (
        (tourist_spot_id IS NOT NULL AND product_id IS NULL) OR
        (tourist_spot_id IS NULL AND product_id IS NOT NULL)
    )
);

-- ========================================
-- 10. BOOKINGS / RESERVATIONS (WITH ARCHIVING)
-- ========================================

CREATE TABLE bookings (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    user_id UUID NOT NULL REFERENCES profiles(id) ON DELETE CASCADE,
    tourist_spot_id UUID REFERENCES tourist_attractions(id),
    product_id UUID REFERENCES products(id),
    
    -- Booking Details
    booking_date TIMESTAMPTZ NOT NULL,
    number_of_guests INTEGER DEFAULT 1,
    special_requests TEXT,
    
    -- Payment
    total_amount DECIMAL(10, 2),
    payment_status VARCHAR(20) DEFAULT 'pending', -- pending, paid, cancelled, refunded
    payment_method VARCHAR(50),
    
    -- Status
    status VARCHAR(20) DEFAULT 'pending', -- pending, confirmed, completed, cancelled
    is_archived BOOLEAN DEFAULT FALSE,
    
    -- Timestamps
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW(),
    deleted_at TIMESTAMPTZ
);

-- ========================================
-- 11. NOTIFICATIONS
-- ========================================

CREATE TABLE notifications (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    user_id UUID NOT NULL REFERENCES profiles(id) ON DELETE CASCADE,
    
    -- Notification Content
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type VARCHAR(50), -- 'info', 'success', 'warning', 'event', 'approval'
    
    -- Related Entity
    related_type VARCHAR(50), -- 'tourist_spot', 'product', 'event', 'booking'
    related_id UUID,
    
    -- Status
    is_read BOOLEAN DEFAULT FALSE,
    read_at TIMESTAMPTZ,
    
    -- Timestamps
    created_at TIMESTAMPTZ DEFAULT NOW(),
    expires_at TIMESTAMPTZ
);

-- ========================================
-- 12. PENDING APPROVALS
-- ========================================

CREATE TABLE pending_approvals (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    entity_type VARCHAR(50) NOT NULL, -- 'tourist_spot', 'product', 'user', 'review'
    entity_id UUID NOT NULL,
    
    -- Submission Details
    submitted_by UUID REFERENCES profiles(id),
    submitted_at TIMESTAMPTZ DEFAULT NOW(),
    
    -- Approval Details
    status VARCHAR(20) DEFAULT 'pending', -- pending, approved, rejected
    reviewed_by UUID REFERENCES profiles(id),
    reviewed_at TIMESTAMPTZ,
    rejection_reason TEXT,
    
    -- Metadata
    data JSONB, -- Store submission data
    
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- ========================================
-- 13. ACTIVITY LOGS
-- ========================================

CREATE TABLE activity_logs (
    id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
    user_id UUID REFERENCES profiles(id),
    
    -- Activity Details
    action VARCHAR(100) NOT NULL, -- 'create', 'update', 'delete', 'login', 'logout', etc.
    entity_type VARCHAR(50), -- 'tourist_spot', 'product', 'user', etc.
    entity_id UUID,
    
    -- Details
    description TEXT,
    ip_address INET,
    user_agent TEXT,
    metadata JSONB,
    
    created_at TIMESTAMPTZ DEFAULT NOW()
);

-- ========================================
-- INDEXES FOR PERFORMANCE
-- ========================================

-- Profiles
CREATE INDEX idx_profiles_email ON profiles(email);
CREATE INDEX idx_profiles_barangay ON profiles(barangay);
CREATE INDEX idx_profiles_is_active ON profiles(is_active) WHERE is_active = TRUE;

-- User Roles
CREATE INDEX idx_user_roles_user_id ON user_roles(user_id);
CREATE INDEX idx_user_roles_role_id ON user_roles(role_id);

-- Tourist Spots
CREATE INDEX idx_tourist_attractions_slug ON tourist_attractions(slug);
CREATE INDEX idx_tourist_attractions_category ON tourist_attractions(category_id);
CREATE INDEX idx_tourist_attractions_status ON tourist_attractions(status);
CREATE INDEX idx_tourist_attractions_barangay ON tourist_attractions(barangay);
CREATE INDEX idx_tourist_attractions_active ON tourist_attractions(is_active) WHERE is_active = TRUE;
CREATE INDEX idx_tourist_attractions_archived ON tourist_attractions(is_archived) WHERE is_archived = FALSE;
CREATE INDEX idx_tourist_attractions_location ON tourist_attractions USING gist(ll_to_earth(latitude, longitude));

-- Products
CREATE INDEX idx_products_slug ON products(slug);
CREATE INDEX idx_products_category ON products(category_id);
CREATE INDEX idx_products_provider ON products(provider_id);
CREATE INDEX idx_products_status ON products(status);
CREATE INDEX idx_products_archived ON products(is_archived) WHERE is_archived = FALSE;

-- Events
CREATE INDEX idx_events_start_date ON events(start_date);
CREATE INDEX idx_events_status ON events(status);
CREATE INDEX idx_events_archived ON events(is_archived) WHERE is_archived = FALSE;

-- Visit History
CREATE INDEX idx_visit_history_tourist ON visit_history(tourist_id);
CREATE INDEX idx_visit_history_spot ON visit_history(tourist_spot_id);
CREATE INDEX idx_visit_history_date ON visit_history(visited_at);

-- Reviews
CREATE INDEX idx_reviews_user ON reviews(user_id);
CREATE INDEX idx_reviews_spot ON reviews(tourist_spot_id);
CREATE INDEX idx_reviews_product ON reviews(product_id);
CREATE INDEX idx_reviews_rating ON reviews(rating);

-- Bookings
CREATE INDEX idx_bookings_user ON bookings(user_id);
CREATE INDEX idx_bookings_date ON bookings(booking_date);
CREATE INDEX idx_bookings_status ON bookings(status);

-- Notifications
CREATE INDEX idx_notifications_user ON notifications(user_id);
CREATE INDEX idx_notifications_unread ON notifications(user_id, is_read) WHERE is_read = FALSE;

-- Activity Logs
CREATE INDEX idx_activity_logs_user ON activity_logs(user_id);
CREATE INDEX idx_activity_logs_action ON activity_logs(action);
CREATE INDEX idx_activity_logs_created ON activity_logs(created_at);

-- ========================================
-- FUNCTIONS & TRIGGERS
-- ========================================

-- Function: Update updated_at timestamp
CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Apply to all tables with updated_at
CREATE TRIGGER update_profiles_updated_at BEFORE UPDATE ON profiles
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_tourist_attractions_updated_at BEFORE UPDATE ON tourist_attractions
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_products_updated_at BEFORE UPDATE ON products
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_events_updated_at BEFORE UPDATE ON events
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_reviews_updated_at BEFORE UPDATE ON reviews
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_bookings_updated_at BEFORE UPDATE ON bookings
    FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

-- Function: Update tourist spot statistics
CREATE OR REPLACE FUNCTION update_tourist_spot_stats()
RETURNS TRIGGER AS $$
BEGIN
    -- Update total visits
    UPDATE tourist_attractions
    SET total_visits = (
        SELECT COUNT(*)
        FROM visit_history
        WHERE tourist_spot_id = NEW.tourist_spot_id
    )
    WHERE id = NEW.tourist_spot_id;
    
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER update_spot_visits AFTER INSERT ON visit_history
    FOR EACH ROW EXECUTE FUNCTION update_tourist_spot_stats();

-- Function: Update average rating
CREATE OR REPLACE FUNCTION update_average_rating()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.tourist_spot_id IS NOT NULL THEN
        UPDATE tourist_attractions
        SET average_rating = (
            SELECT COALESCE(AVG(rating), 0)
            FROM reviews
            WHERE tourist_spot_id = NEW.tourist_spot_id
            AND is_visible = TRUE
            AND is_archived = FALSE
        )
        WHERE id = NEW.tourist_spot_id;
    END IF;
    
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER update_spot_rating AFTER INSERT OR UPDATE ON reviews
    FOR EACH ROW EXECUTE FUNCTION update_average_rating();

-- ========================================
-- ROW LEVEL SECURITY (RLS) POLICIES
-- ========================================

-- Enable RLS on all tables
ALTER TABLE profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE user_roles ENABLE ROW LEVEL SECURITY;
ALTER TABLE tourist_attractions ENABLE ROW LEVEL SECURITY;
ALTER TABLE products ENABLE ROW LEVEL SECURITY;
ALTER TABLE events ENABLE ROW LEVEL SECURITY;
ALTER TABLE visit_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE reviews ENABLE ROW LEVEL SECURITY;
ALTER TABLE bookings ENABLE ROW LEVEL SECURITY;
ALTER TABLE notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE pending_approvals ENABLE ROW LEVEL SECURITY;
ALTER TABLE activity_logs ENABLE ROW LEVEL SECURITY;

-- ========================================
-- PROFILES POLICIES
-- ========================================

-- Users can view their own profile and non-archived profiles
CREATE POLICY "Users can view profiles"
ON profiles FOR SELECT
USING (
    id = auth.uid() OR
    (is_archived = FALSE AND is_active = TRUE)
);

-- Users can update their own profile
CREATE POLICY "Users can update own profile"
ON profiles FOR UPDATE
USING (id = auth.uid());

-- Admins can do everything
CREATE POLICY "Admins can manage profiles"
ON profiles FOR ALL
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name = 'admin'
    )
);

-- ========================================
-- TOURIST SPOTS POLICIES
-- ========================================

-- Everyone can view approved, active, non-archived spots
CREATE POLICY "Public can view approved spots"
ON tourist_attractions FOR SELECT
USING (
    status = 'approved' AND
    is_active = TRUE AND
    is_archived = FALSE
);

-- Staff and Admins can view all spots
CREATE POLICY "Staff can view all spots"
ON tourist_attractions FOR SELECT
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff', 'barangay_staff')
    )
);

-- Staff and Admins can create spots
CREATE POLICY "Staff can create spots"
ON tourist_attractions FOR INSERT
WITH CHECK (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff', 'barangay_staff')
    )
);

-- Staff and Admins can update spots
CREATE POLICY "Staff can update spots"
ON tourist_attractions FOR UPDATE
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff', 'barangay_staff')
    )
);

-- Only Admins can delete/archive spots
CREATE POLICY "Admins can delete spots"
ON tourist_attractions FOR DELETE
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name = 'admin'
    )
);

-- ========================================
-- PRODUCTS POLICIES (Similar structure)
-- ========================================

CREATE POLICY "Public can view approved products"
ON products FOR SELECT
USING (
    status = 'approved' AND
    is_active = TRUE AND
    is_archived = FALSE
);

CREATE POLICY "Providers can view own products"
ON products FOR SELECT
USING (provider_id = auth.uid());

CREATE POLICY "Staff can view all products"
ON products FOR SELECT
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff', 'barangay_staff')
    )
);

CREATE POLICY "Providers can create products"
ON products FOR INSERT
WITH CHECK (
    provider_id = auth.uid() OR
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff', 'barangay_staff', 'provider')
    )
);

CREATE POLICY "Providers can update own products"
ON products FOR UPDATE
USING (
    provider_id = auth.uid() OR
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff')
    )
);

-- ========================================
-- VISIT HISTORY POLICIES
-- ========================================

CREATE POLICY "Users can view own visit history"
ON visit_history FOR SELECT
USING (tourist_id = auth.uid());

CREATE POLICY "Users can create own visit history"
ON visit_history FOR INSERT
WITH CHECK (tourist_id = auth.uid());

CREATE POLICY "Staff can view all visit history"
ON visit_history FOR SELECT
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff')
    )
);

-- ========================================
-- REVIEWS POLICIES
-- ========================================

CREATE POLICY "Public can view visible reviews"
ON reviews FOR SELECT
USING (is_visible = TRUE AND is_archived = FALSE);

CREATE POLICY "Users can create reviews"
ON reviews FOR INSERT
WITH CHECK (user_id = auth.uid());

CREATE POLICY "Users can update own reviews"
ON reviews FOR UPDATE
USING (user_id = auth.uid());

CREATE POLICY "Staff can manage all reviews"
ON reviews FOR ALL
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff')
    )
);

-- ========================================
-- BOOKINGS POLICIES
-- ========================================

CREATE POLICY "Users can view own bookings"
ON bookings FOR SELECT
USING (user_id = auth.uid());

CREATE POLICY "Users can create bookings"
ON bookings FOR INSERT
WITH CHECK (user_id = auth.uid());

CREATE POLICY "Users can update own bookings"
ON bookings FOR UPDATE
USING (user_id = auth.uid());

CREATE POLICY "Staff can view all bookings"
ON bookings FOR SELECT
USING (
    EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = auth.uid()
        AND r.name IN ('admin', 'staff')
    )
);

-- ========================================
-- NOTIFICATIONS POLICIES
-- ========================================

CREATE POLICY "Users can view own notifications"
ON notifications FOR SELECT
USING (user_id = auth.uid());

CREATE POLICY "System can create notifications"
ON notifications FOR INSERT
WITH CHECK (TRUE);

CREATE POLICY "Users can update own notifications"
ON notifications FOR UPDATE
USING (user_id = auth.uid());

-- ========================================
-- SAMPLE DATA (Optional - for testing)
-- ========================================

-- Note: Actual user creation happens through Supabase Auth
-- This is just for reference

/*
-- Sample Admin User (create via Supabase Auth first)
INSERT INTO profiles (id, email, full_name, is_active)
VALUES (
    'admin-uuid-here',
    'admin@opol.gov.ph',
    'Admin User',
    TRUE
);

INSERT INTO user_roles (user_id, role_id)
SELECT 
    'admin-uuid-here',
    id
FROM roles
WHERE name = 'admin';
*/

-- ========================================
-- HELPER FUNCTIONS
-- ========================================

-- Function to archive instead of delete
CREATE OR REPLACE FUNCTION archive_record()
RETURNS TRIGGER AS $$
BEGIN
    -- Prevent actual deletion, set archived instead
    UPDATE tourist_attractions
    SET is_archived = TRUE, deleted_at = NOW()
    WHERE id = OLD.id;
    
    RETURN NULL; -- Prevent the DELETE
END;
$$ LANGUAGE plpgsql;

-- Function to get user roles
CREATE OR REPLACE FUNCTION get_user_roles(user_uuid UUID)
RETURNS TABLE(role_name VARCHAR) AS $$
BEGIN
    RETURN QUERY
    SELECT r.name
    FROM user_roles ur
    JOIN roles r ON ur.role_id = r.id
    WHERE ur.user_id = user_uuid;
END;
$$ LANGUAGE plpgsql;

-- Function to check if user has role
CREATE OR REPLACE FUNCTION user_has_role(user_uuid UUID, role_name_param VARCHAR)
RETURNS BOOLEAN AS $$
BEGIN
    RETURN EXISTS (
        SELECT 1
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        WHERE ur.user_id = user_uuid
        AND r.name = role_name_param
    );
END;
$$ LANGUAGE plpgsql;

-- ========================================
-- VIEWS FOR COMMON QUERIES
-- ========================================

-- View: Active Tourist Spots with Category
CREATE VIEW v_active_tourist_attractions AS
SELECT 
    ts.*,
    c.name as category_name,
    c.icon as category_icon,
    c.color as category_color,
    p.full_name as created_by_name
FROM tourist_attractions ts
LEFT JOIN categories c ON ts.category_id = c.id
LEFT JOIN profiles p ON ts.created_by = p.id
WHERE ts.is_active = TRUE 
AND ts.is_archived = FALSE 
AND ts.status = 'approved';

-- View: User with Roles
CREATE VIEW v_users_with_roles AS
SELECT 
    p.*,
    ARRAY_AGG(r.name) as roles,
    ARRAY_AGG(r.display_name) as role_display_names
FROM profiles p
LEFT JOIN user_roles ur ON p.id = ur.user_id
LEFT JOIN roles r ON ur.role_id = r.id
WHERE p.is_archived = FALSE
GROUP BY p.id;

-- ========================================
-- COMPLETE! Database schema ready for use
-- ========================================

-- To test the schema:
-- 1. Create a Supabase project
-- 2. Run this SQL in the SQL Editor
-- 3. Create users via Supabase Auth
-- 4. Insert profiles and assign roles
-- 5. Test RLS policies with different user roles
