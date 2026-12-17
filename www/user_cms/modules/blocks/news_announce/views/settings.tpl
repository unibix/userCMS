<div id="news_announce_settings">
    <div class="form-group">
        <label for="news_announce_count_news">Количество новостей:</label>
        <input id="news_announce_count_news" type="text" name="count_news" value="<?=$params['count_news']?>">
    </div>
    <div class="form-group">
        <label for="news_announce_category_id">Категория:</label>
        <select id="news_announce_category_id" name="category_id">
        <?php foreach ($categories as $category) {
            echo '<option';
            if ($category['id'] == $params['category_id']) echo ' selected';
            echo ' value="'.$category['id'].'">'.$category['header'].'</option>';
        } ?>
        </select>
    </div>
    <div class="form-group form-check">
        <input id="news_announce_show_overview" type="checkbox" name="show_overview" <?=$params['show_overview'] ? 'checked' : ''?>>
        <label for="news_announce_show_overview">Отображать краткую новость</label>
    </div>
    <div class="form-group form-check">
        <input id="news_announce_show_photo" type="checkbox" name="show_photo" <?=$params['show_photo'] ? 'checked' : ''?>>
        <label for="news_announce_show_photo">Отображать фото</label>
    </div>
    <div class="form-group form-check">
        <input id="news_announce_show_all_news_link" type="checkbox" name="show_all_news_link" <?=$params['show_all_news_link'] ? 'checked' : ''?>>
        <label for="news_announce_show_all_news_link">Отображать ссылку на все новости</label>
    </div>
</div>
