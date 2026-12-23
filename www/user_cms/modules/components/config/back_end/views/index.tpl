<main id="main" class="main config">
    <h1 class="page_name"><?php echo $page_name ; ?></h1>
    <?php if($success) { ?>
    <div class="alert alert-success" role="alert">
        <?php echo $success; ?>
    </div>
    <?php } ?>
    <?php if(!empty($theme_shortcode_warning)) { ?>
    <div class="alert alert-warning" role="alert">
        <?php echo $theme_shortcode_warning; ?>
    </div>
    <?php } ?>
    <?php if($errors) { ?>
    <div class="alert alert-danger" role="alert">
    <?php foreach($errors as $error) { ?>
        <?php echo $error; ?><br>
    <?php } ?>
    </div>
    <?php } ?>
    <form method="post" action="">
        <div class="form-group">
            <label for="s_name">Название сайта:</label>
            <input id="s_name" type="text" name="site_name" value="<?php echo $config['site_name']; ?>" >
        </div>
        
        <div class="form-group">
            <label for="s_slogan">Слоган:</label>
            <input id="s_slogan" type="text" name="site_slogan" value="<?php echo $config['site_slogan']; ?>">
        </div>

        <div class="form-group">
            <label for="s_email">Основной e-mail:</label>
            <input id="s_email" type="text" name="site_email" value="<?php echo $config['site_email']; ?>">
        </div>

        <div class="form-group">
            <label for="s_email2">Дополнительный e-mail:</label>
            <input id="s_email2" type="text" name="site_email2" value="<?php echo $config['site_email2']; ?>">
        </div>

        <div class="form-group">
            <label for="s_phone">Контактный телефон:</label>
            <input id="s_phone" type="text" name="site_phone" value="<?php echo $config['site_phone']; ?>">
        </div>
        
        <div class="form-group">
            <label for="s_url">Адрес сайта:</label>
            <input id="s_url" type="text" name="site_url" value="<?php echo $config['site_url']; ?>" >
        </div>

        <div class="form-group">
            <label for="s_p_address">Почтовый адрес:</label>
            <input id="s_p_address" type="text" name="site_address" value="<?php echo $config['site_address']; ?>" >  
        </div>
        
        <div class="form-group">
            <label for="s_theme">Тема сайта:</label>
            <select id="s_theme" name="site_theme">
                <?php foreach($themes as $theme) { 
                    $attr = ($theme == $config['site_theme']) ? 'selected' : ''; ?>
                <option <?php echo $attr; ?> value="<?php echo $theme; ?>"><?php echo $theme; ?></option>
                <?php } ?>
            </select>
        </div>
        
        <div class="form-group">
            <label for="e_reporting">Вывод ошибок:<a class="help" href="http://php.net/manual/ru/errorfunc.constants.php" target="_blank"></a></label>
            <input id="e_reporting" type="text" name="error_reporting" value="<?php echo $config['error_reporting']; ?>" >
        </div>

        <div class="form-group">
            <label for="s_zone">Временная зона:</label>
            <select id="s_zone" name="timezone">
                <?php foreach ($zones as $key => $zone) { ?>
                    <option <?php if(date_default_timezone_get() == $zone) { echo 'selected'; } ?> value="<?=$zone?>"><?=$zone?></option>
                <?php } ?>
            </select>
        </div>

        <div class="form-group form-check">
            <input id="db_e_reporting" type="checkbox" name="db_error_reporting" value="1" <?php if((int)$config['db_error_reporting'] > 0) { ?> checked <?php } ?> >
            <label for="db_e_reporting">Вывод ошибок базы данных</label>
        </div>
        <div class="form-group form-check">
            <input id="maintenance" type="checkbox" name="maintenance" value="1" <?php if((int)$config['maintenance'] > 0) { ?> checked <?php } ?> >
            <label for="maintenance">Временно закрыть сайт на обслуживание</label>
        </div>
        
        <input type="submit" value="Сохранить изменения" name="edit_config" class="btn btn-primary">
    </form>

    <?php
    $profile = isset($profile) && is_array($profile) ? $profile : array();
    $pv = function ($key, $default = '') use ($profile) {
        return htmlspecialchars(isset($profile[$key]) ? (string)$profile[$key] : $default, ENT_QUOTES, 'UTF-8');
    };
    $org_types = array(
        'Organization'        => 'Organization — организация (по умолчанию)',
        'LocalBusiness'       => 'LocalBusiness — локальный бизнес',
        'Store'               => 'Store — магазин',
        'OnlineStore'         => 'OnlineStore — интернет-магазин',
        'ProfessionalService' => 'ProfessionalService — профессиональные услуги',
        'Corporation'         => 'Corporation — корпорация',
        'Person'              => 'Person — частное лицо',
        'none'                => 'Не выводить организацию',
    );
    $org_type = isset($profile['org_type']) && isset($org_types[$profile['org_type']]) ? $profile['org_type'] : 'Organization';
    ?>

    <h2>Профиль организации (Schema.org / Open Graph)</h2>
    <p>Данные выводятся в JSON-LD (Organization / LocalBusiness) на всех страницах сайта и используются как значения по умолчанию для Open Graph и Twitter Cards. Пустые поля не выводятся; если таблица отсутствует или поля пусты, берутся значения из основных настроек сайта.</p>
    <form method="post" action="">
        <div class="form-group">
            <label for="p_org_type">Тип организации в разметке:</label>
            <select id="p_org_type" name="org_type">
                <?php foreach ($org_types as $value => $label) { ?>
                    <option value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>" <?php if ($org_type === $value) { echo 'selected'; } ?>><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></option>
                <?php } ?>
            </select>
        </div>

        <div class="form-group">
            <label for="p_name">Название организации (по умолчанию — название сайта):</label>
            <input id="p_name" type="text" name="name" value="<?php echo $pv('name'); ?>">
        </div>

        <div class="form-group">
            <label for="p_legal_name">Юридическое название:</label>
            <input id="p_legal_name" type="text" name="legal_name" value="<?php echo $pv('legal_name'); ?>">
        </div>

        <div class="form-group">
            <label for="p_description">Описание организации:</label>
            <textarea id="p_description" name="description" rows="3"><?php echo $pv('description'); ?></textarea>
        </div>

        <div class="form-group">
            <label for="p_phone">Телефон (по умолчанию — телефон сайта):</label>
            <input id="p_phone" type="text" name="phone" value="<?php echo $pv('phone'); ?>">
        </div>

        <div class="form-group">
            <label for="p_email">E-mail (по умолчанию — e-mail сайта):</label>
            <input id="p_email" type="text" name="email" value="<?php echo $pv('email'); ?>">
        </div>

        <div class="form-group">
            <label for="p_postal_code">Почтовый индекс:</label>
            <input id="p_postal_code" type="text" name="postal_code" value="<?php echo $pv('postal_code'); ?>">
        </div>

        <div class="form-group">
            <label for="p_country">Страна (код или название, например RU):</label>
            <input id="p_country" type="text" name="country" value="<?php echo $pv('country'); ?>">
        </div>

        <div class="form-group">
            <label for="p_region">Регион:</label>
            <input id="p_region" type="text" name="region" value="<?php echo $pv('region'); ?>">
        </div>

        <div class="form-group">
            <label for="p_locality">Населённый пункт:</label>
            <input id="p_locality" type="text" name="locality" value="<?php echo $pv('locality'); ?>">
        </div>

        <div class="form-group">
            <label for="p_street">Улица:</label>
            <input id="p_street" type="text" name="street" value="<?php echo $pv('street'); ?>">
        </div>

        <div class="form-group">
            <label for="p_house">Дом / офис:</label>
            <input id="p_house" type="text" name="house" value="<?php echo $pv('house'); ?>">
        </div>

        <div class="form-group">
            <label for="p_lat">Широта (для GeoCoordinates):</label>
            <input id="p_lat" type="text" name="lat" value="<?php echo $pv('lat'); ?>">
        </div>

        <div class="form-group">
            <label for="p_lng">Долгота (для GeoCoordinates):</label>
            <input id="p_lng" type="text" name="lng" value="<?php echo $pv('lng'); ?>">
        </div>

        <div class="form-group">
            <label for="p_opening_hours">Часы работы (по строке на интервал, например Mo-Fr 09:00-18:00):</label>
            <textarea id="p_opening_hours" name="opening_hours" rows="3"><?php echo $pv('opening_hours'); ?></textarea>
        </div>

        <div class="form-group">
            <label for="p_price_range">Ценовой диапазон (например: от 1000 ₽):</label>
            <input id="p_price_range" type="text" name="price_range" value="<?php echo $pv('price_range'); ?>">
        </div>

        <div class="form-group">
            <label for="p_same_as">Ссылки на соцсети и профили (по одной на строку или JSON-массив):</label>
            <textarea id="p_same_as" name="same_as" rows="3"><?php echo $pv('same_as'); ?></textarea>
        </div>

        <div class="form-group">
            <label for="p_logo">Логотип (путь от корня сайта или URL; пусто — логотип темы):</label>
            <input id="p_logo" type="text" name="logo" value="<?php echo $pv('logo'); ?>">
        </div>

        <div class="form-group">
            <label for="p_default_og_image">Изображение по умолчанию для og:image (путь или URL):</label>
            <input id="p_default_og_image" type="text" name="default_og_image" value="<?php echo $pv('default_og_image'); ?>">
        </div>

        <div class="form-group">
            <label for="p_language">Язык сайта (для html lang и inLanguage, например ru или en-US):</label>
            <input id="p_language" type="text" name="language" value="<?php echo $pv('language', 'ru'); ?>">
        </div>

        <div class="form-group">
            <label for="p_locale">Локаль Open Graph (например ru_RU; пусто — определяется по языку):</label>
            <input id="p_locale" type="text" name="locale" value="<?php echo $pv('locale'); ?>">
        </div>

        <div class="form-group">
            <label for="p_twitter_site">Twitter/X аккаунт сайта (@name):</label>
            <input id="p_twitter_site" type="text" name="twitter_site" value="<?php echo $pv('twitter_site'); ?>">
        </div>

        <div class="form-group">
            <label for="p_twitter_creator">Twitter/X аккаунт автора (@name):</label>
            <input id="p_twitter_creator" type="text" name="twitter_creator" value="<?php echo $pv('twitter_creator'); ?>">
        </div>

        <div class="form-group">
            <label for="p_google_verification">Код подтверждения Google Search Console:</label>
            <input id="p_google_verification" type="text" name="google_verification" value="<?php echo $pv('google_verification'); ?>">
        </div>

        <div class="form-group">
            <label for="p_yandex_verification">Код подтверждения Яндекс.Вебмастер:</label>
            <input id="p_yandex_verification" type="text" name="yandex_verification" value="<?php echo $pv('yandex_verification'); ?>">
        </div>

        <div class="form-group">
            <label for="p_tax_id">ИНН:</label>
            <input id="p_tax_id" type="text" name="tax_id" value="<?php echo $pv('tax_id'); ?>">
        </div>

        <div class="form-group">
            <label for="p_registration_number">ОГРН / регистрационный номер:</label>
            <input id="p_registration_number" type="text" name="registration_number" value="<?php echo $pv('registration_number'); ?>">
        </div>

        <input type="submit" value="Сохранить профиль" name="edit_profile" class="btn btn-primary">
    </form>
</main>
