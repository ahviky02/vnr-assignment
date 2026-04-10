

<div class="container">

<form action="{{ route('profile.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    <h1>Profile</h1>
    <lable for="profile-picture">Profile Picture:</label>

    <input type="file" name="profile_picture" id="profile-picture" accept="image/*">
    <label for="name">Name:</label>
    <input type="text" name="name" id="name" placeholder="Name">
    <label for="email">Email:</label>
    <input type="email" name="email" id="email" placeholder="Email">
    <label for="phone">Phone:</label>
    <input type="tel" name="phone" id="phone" placeholder="Phone">
    <label for="password">Password:</label>
    <input type="password" name="password" id="password" placeholder="Password">
    <button>Save</button>
    </form>
</div>

