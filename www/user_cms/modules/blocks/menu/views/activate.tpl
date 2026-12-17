<?php if($menus) { ?>
  <div class="form-group">
    <h2>Выберите меню:</h2>
    <div class="form-options">
      <?php foreach($menus as $menu) { ?>
      <div class="form-check">
        <input id="menu_<?php echo $menu['id']; ?>" type="radio" name="menu" value="<?php echo $menu['id']; ?>">
        <label for="menu_<?php echo $menu['id']; ?>"><?php echo $menu['name']; ?></label>
      </div>
      <?php } ?>
    </div>
  </div>
<?php } ?>
