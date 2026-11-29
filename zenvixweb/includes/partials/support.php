<?php if (!donation_visible()) return; ?>
    <!-- Support / Donation Section (managed in Admin → Donations) -->
    <section class="section support-section" id="support">
        <div class="container">
            <div class="section-header">
                <span class="support-kicker"><i data-lucide="heart"></i> Open source, free forever</span>
                <h2 class="section-title"><?= e(c('donation.title')) ?></h2>
                <p class="section-subtitle"><?= fmt(c('donation.subtitle')) ?></p>
            </div>

            <div class="support-grid">
                <?php if (c('donation.upi_id') !== '' || c('donation.upi_qr') !== ''): ?>
                <div class="support-card glass-card">
                    <div class="support-card-head">
                        <span class="support-flag"><span class="india-dot saffron"></span><span class="india-dot white"></span><span class="india-dot green"></span></span>
                        <div>
                            <h3>Pay with UPI</h3>
                            <p>For supporters in India</p>
                        </div>
                    </div>
                    <?php if (c('donation.upi_qr') !== ''): ?>
                    <div class="support-qr">
                        <img src="<?= e(c('donation.upi_qr')) ?>" alt="UPI QR code to support Zenvix" loading="lazy" width="200" height="200">
                    </div>
                    <p class="support-note"><?= fmt(c('donation.upi_note')) ?></p>
                    <?php elseif (c('donation.upi_id') !== ''): ?>
                    <!-- No QR uploaded: draw a standard UPI QR (upi://pay) in the browser. -->
                    <div class="support-qr" id="upi-qr" data-upi="<?= e(upi_link()) ?>" role="img" aria-label="UPI QR code to support Zenvix"></div>
                    <p class="support-note"><?= fmt(c('donation.upi_note')) ?></p>
                    <?php endif; ?>

                                        <?php if (c('donation.upi_id') !== ''): ?>
                    <div class="support-upi">
                        <span class="support-upi-label">UPI ID</span>
                        <code id="upi-id"><?= e(c('donation.upi_id')) ?></code>
                        <button type="button" class="support-copy" data-copy="#upi-id" aria-label="Copy UPI ID"><i data-lucide="copy"></i><span>Copy</span></button>
                    </div>
                    <a href="<?= e(upi_link()) ?>" class="btn btn-primary support-upi-app"><i data-lucide="smartphone"></i> Pay with UPI app</a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <?php if ($methods = donation_methods()): ?>
                <div class="support-card glass-card">
                    <div class="support-card-head">
                        <span class="support-globe"><i data-lucide="globe"></i></span>
                        <div>
                            <h3>From anywhere</h3>
                            <p>Cards, PayPal and more</p>
                        </div>
                    </div>
                    <div class="support-methods">
                        <?php foreach ($methods as $m): ?>
                        <a class="support-method" href="<?= e($m['url']) ?>" target="_blank" rel="noopener noreferrer">
                            <span class="support-method-icon"><i data-lucide="<?= e(method_icon($m['name'])) ?>"></i></span>
                            <span class="support-method-text"><strong><?= e($m['name']) ?></strong><?php if (!empty($m['text'])): ?><small><?= e($m['text']) ?></small><?php endif; ?></span>
                            <i data-lucide="arrow-up-right" class="support-method-arrow"></i>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <?php if (c('donation.upi_qr') === '' && c('donation.upi_id') !== ''): ?>
            <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" defer></script>
            <?php endif; ?>
            <?php if (c('donation.disclaimer') !== ''): ?>
            <p class="support-disclaimer"><i data-lucide="info"></i> <?= fmt(c('donation.disclaimer')) ?></p>
            <?php endif; ?>
        </div>
    </section>
